<?php declare(strict_types=1);

namespace Yireo\AdminAutoLoginTestFixture\Controller\Index;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\DeploymentConfig\Reader;
use Magento\Framework\App\DeploymentConfig\Writer\PhpFormatter;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\State;
use Magento\Framework\Config\File\ConfigFilePool;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Filesystem;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use Magento\Store\Model\ScopeInterface;
use Magento\User\Model\ResourceModel\User as UserResource;
use RuntimeException;
use Throwable;

class Configure implements HttpPostActionInterface, CsrfAwareActionInterface
{
    private const TOKEN_PATH = 'loki/functional_tests/token';
    private const ENV_SECTION = 'yireo_admin_autologin';

    public function __construct(
        private readonly HttpRequest $request,
        private readonly JsonFactory $jsonFactory,
        private readonly JsonSerializer $jsonSerializer,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Reader $deploymentConfigReader,
        private readonly PhpFormatter $phpFormatter,
        private readonly ConfigFilePool $configFilePool,
        private readonly Filesystem $filesystem,
        private readonly DeploymentConfig $deploymentConfig,
        private readonly UserResource $userResource,
        private readonly State $appState,
        private readonly FrontNameResolver $frontNameResolver,
        private readonly ModuleManager $moduleManager
    ) {
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $token = (string)$this->scopeConfig->getValue(self::TOKEN_PATH, ScopeInterface::SCOPE_STORE);
        if ($token === '' || !hash_equals($token, (string)$this->request->getParam('token'))) {
            return $result->setHttpResponseCode(403)->setData(['error' => 'Invalid token']);
        }

        try {
            $config = $this->jsonSerializer->unserialize((string)$this->request->getParam('config', '{}'));
            $config = is_array($config) ? $config : [];

            if (array_key_exists('autologin', $config)) {
                $this->saveEnvSection(is_array($config['autologin']) ? $config['autologin'] : null);
            }

            if (isset($config['user']) && is_array($config['user'])) {
                $this->updateUser(
                    (string)($config['user']['username'] ?? ''),
                    (bool)($config['user']['is_active'] ?? true),
                    (bool)($config['user']['locked'] ?? false)
                );
            }
        } catch (Throwable $exception) {
            return $result->setHttpResponseCode(500)->setData(['error' => $exception->getMessage()]);
        }

        return $result->setData([
            'mode' => $this->appState->getMode(),
            'admin_path' => (string)$this->frontNameResolver->getFrontName(),
            'remote_address' => (string)$this->request->getServer('REMOTE_ADDR', ''),
            'two_factor_auth' => $this->moduleManager->isEnabled('Magento_TwoFactorAuth'),
        ]);
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    private function saveEnvSection(?array $settings): void
    {
        $env = $this->deploymentConfigReader->load(ConfigFilePool::APP_ENV);
        unset($env[self::ENV_SECTION]);
        if ($settings !== null) {
            $env[self::ENV_SECTION] = $settings;
        }

        $path = $this->configFilePool->getPath(ConfigFilePool::APP_ENV);
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::CONFIG);
        $directory->writeFile($path, $this->phpFormatter->format($env));

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($directory->getAbsolutePath($path), true);
        }

        $this->deploymentConfig->resetData();
    }

    private function updateUser(string $username, bool $isActive, bool $isLocked): void
    {
        $connection = $this->userResource->getConnection();
        $table = $this->userResource->getMainTable();
        $userId = (int)$connection->fetchOne(
            $connection->select()->from($table, 'user_id')->where('username = ?', $username)
        );
        if ($userId === 0) {
            throw new RuntimeException(sprintf('Admin user "%s" does not exist', $username));
        }

        $connection->update($table, ['is_active' => (int)$isActive], ['user_id = ?' => $userId]);

        if ($isLocked) {
            $this->userResource->lock([$userId], 0, 3600);
            return;
        }

        $this->userResource->unlock([$userId]);
    }
}
