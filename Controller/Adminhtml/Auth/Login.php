<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Controller\Adminhtml\Auth;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Yireo\AdminAutoLogin\Config\Config;
use Yireo\AdminAutoLogin\Model\AutoLogin;
use Yireo\AdminAutoLogin\Util\IpMatcher;

class Login implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Validator $formKeyValidator,
        private readonly Config $config,
        private readonly IpMatcher $ipMatcher,
        private readonly AuthSession $authSession,
        private readonly AutoLogin $autoLogin,
        private readonly UrlInterface $backendUrl,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messageManager
    ) {
    }

    public function execute(): Redirect
    {
        $result = $this->redirectFactory->create();
        $loginUrl = $this->backendUrl->getUrl('adminhtml/auth/login');
        if (!$this->request instanceof Http || !$this->request->isPost()) {
            return $result->setUrl($loginUrl);
        }

        $formKey = $this->request->getPostValue('form_key');
        if (!is_string($formKey)
            || $formKey !== $this->request->getParam('form_key')
            || !$this->formKeyValidator->validate($this->request)
        ) {
            return $result->setUrl($loginUrl);
        }

        if ($this->authSession->isLoggedIn()) {
            return $result->setUrl($this->backendUrl->getUrl($this->backendUrl->getStartupPageUrl()));
        }

        $ip = (string)$this->request->getServer('REMOTE_ADDR', '');
        if ($this->config->isEnabled()
            && $this->ipMatcher->matches($ip, $this->config->getAllowedIps())
            && $this->autoLogin->login($this->config->getUsername(), $ip)
        ) {
            return $result->setUrl($this->backendUrl->getUrl($this->backendUrl->getStartupPageUrl()));
        }

        $this->messageManager->addErrorMessage((string)__('Development sign-in is unavailable.'));
        return $result->setUrl($loginUrl);
    }
}
