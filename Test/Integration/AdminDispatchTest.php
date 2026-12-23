<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Integration;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Bootstrap as TestFrameworkBootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;
use Yireo\AdminAutoLogin\Config\Config;
use Yireo\AdminAutoLogin\Test\Integration\Traits\CreatesAutoLoginConfig;

#[AppArea('adminhtml')]
#[AppIsolation(true)]
#[DbIsolation(true)]
class AdminDispatchTest extends AbstractController
{
    use CreatesAutoLoginConfig;

    private const SIGN_IN_PATH = 'backend/yireo_adminautologin/auth/login';

    protected function setUp(): void
    {
        parent::setUp();
        $this->_objectManager->get(UrlInterface::class)->turnOffSecretKey();
        $this->getAuthSession()->setUser(null);
        $this->getHttpRequest()->getServer()->set('REMOTE_ADDR', '127.0.0.1');
    }

    protected function tearDown(): void
    {
        $this->getAuthSession()->setUser(null);
        $this->_objectManager->get(UrlInterface::class)->turnOnSecretKey();
        parent::tearDown();
    }

    public function testOpeningAdminShowsLoginFormWithoutSigningIn(): void
    {
        $this->enableDevelopmentSignIn();
        $this->dispatch('backend/admin/dashboard/index');

        $this->assertFalse((bool)$this->getAuthSession()->isLoggedIn());
        $this->assertSame('auth', $this->getHttpRequest()->getControllerName());
        $this->assertSame('login', $this->getHttpRequest()->getActionName());
    }

    public function testSignInRouteDoesNotAcceptGet(): void
    {
        $this->enableDevelopmentSignIn();
        $this->dispatch(self::SIGN_IN_PATH);

        $this->assertFalse((bool)$this->getAuthSession()->isLoggedIn());
    }

    public function testSignInRouteRejectsInvalidFormKey(): void
    {
        $this->enableDevelopmentSignIn();
        $this->getHttpRequest()->setMethod('POST');
        $this->getHttpRequest()->setPostValue('form_key', 'invalid');
        $this->dispatch(self::SIGN_IN_PATH);

        $this->assertFalse((bool)$this->getAuthSession()->isLoggedIn());
    }

    public function testSignInRouteAcceptsValidPost(): void
    {
        $this->enableDevelopmentSignIn();
        $this->getHttpRequest()->setMethod('POST');
        $this->dispatch(self::SIGN_IN_PATH);

        $authSession = $this->getAuthSession();
        $this->assertTrue((bool)$authSession->isLoggedIn());
        $this->assertSame(TestFrameworkBootstrap::ADMIN_NAME, $authSession->getUser()->getUserName());
    }

    private function getHttpRequest(): HttpRequest
    {
        $request = $this->getRequest();
        if (!$request instanceof HttpRequest) {
            $this->fail('Request is no HTTP request');
        }

        return $request;
    }

    private function enableDevelopmentSignIn(): void
    {
        $this->_objectManager->addSharedInstance(
            $this->createConfig(TestFrameworkBootstrap::ADMIN_NAME),
            Config::class
        );
    }

    private function getAuthSession(): AuthSession
    {
        return $this->_objectManager->get(AuthSession::class);
    }
}
