<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Integration\Traits;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\TestFramework\Helper\Bootstrap;
use Yireo\AdminAutoLogin\Config\Config;
use Yireo\AdminAutoLogin\Plugin\AutoLoginBeforeDispatch;

trait CreatesAutoLoginPlugin
{
    private function createPlugin(
        string $username,
        mixed $enabled = true,
        string $mode = State::MODE_DEVELOPER,
        string $ip = '127.0.0.1',
        mixed $allowedIps = null
    ): AutoLoginBeforeDispatch {
        $objectManager = Bootstrap::getObjectManager();

        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $values = [
            'yireo_admin_autologin/enabled' => $enabled,
            'yireo_admin_autologin/username' => $username,
            'yireo_admin_autologin/allowed_ips' => $allowedIps,
        ];
        $deploymentConfig->method('get')->willReturnCallback(
            fn ($key = null, $defaultValue = null) => $values[$key] ?? $defaultValue
        );

        $config = $objectManager->create(Config::class, [
            'deploymentConfig' => $deploymentConfig,
            'appState' => $objectManager->create(State::class, ['mode' => $mode]),
        ]);

        $remoteAddress = $this->createMock(RemoteAddress::class);
        $remoteAddress->method('getRemoteAddress')->willReturn($ip);

        return $objectManager->create(AutoLoginBeforeDispatch::class, [
            'config' => $config,
            'remoteAddress' => $remoteAddress,
        ]);
    }
}
