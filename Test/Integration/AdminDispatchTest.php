<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Integration;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\Model\UrlInterface;
use Magento\TestFramework\Bootstrap as TestFrameworkBootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;
use Yireo\AdminAutoLogin\Plugin\AutoLoginBeforeDispatch;
use Yireo\AdminAutoLogin\Test\Integration\Traits\CreatesAutoLoginPlugin;

#[AppArea('adminhtml')]
#[AppIsolation(true)]
#[DbIsolation(true)]
class AdminDispatchTest extends AbstractController
{
    use CreatesAutoLoginPlugin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->_objectManager->get(UrlInterface::class)->turnOffSecretKey();
        $this->getAuthSession()->setUser(null);
    }

    protected function tearDown(): void
    {
        $this->getAuthSession()->setUser(null);
        $this->_objectManager->get(UrlInterface::class)->turnOnSecretKey();
        parent::tearDown();
    }

    public function testAdminPageIsShownWithoutLoginForm(): void
    {
        $this->usePlugin($this->createPlugin(TestFrameworkBootstrap::ADMIN_NAME));
        $this->dispatch('backend/admin/dashboard/index');

        $authSession = $this->getAuthSession();
        $this->assertTrue((bool)$authSession->isLoggedIn());
        $this->assertSame(TestFrameworkBootstrap::ADMIN_NAME, $authSession->getUser()->getUserName());
        $this->assertDispatchedTo('dashboard', 'index');
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
    }

    public function testLoginFormIsShownWhenDisabled(): void
    {
        $this->usePlugin($this->createPlugin(TestFrameworkBootstrap::ADMIN_NAME, enabled: false));
        $this->dispatch('backend/admin/dashboard/index');

        $this->assertFalse((bool)$this->getAuthSession()->isLoggedIn());
        $this->assertDispatchedTo('auth', 'login');
    }

    public function testLoginFormIsShownForDisallowedIp(): void
    {
        $this->usePlugin($this->createPlugin(TestFrameworkBootstrap::ADMIN_NAME, ip: '8.8.8.8'));
        $this->dispatch('backend/admin/dashboard/index');

        $this->assertFalse((bool)$this->getAuthSession()->isLoggedIn());
        $this->assertDispatchedTo('auth', 'login');
    }

    private function assertDispatchedTo(string $controllerName, string $actionName): void
    {
        $this->assertSame('adminhtml', $this->getRequest()->getRouteName());
        $this->assertSame($controllerName, $this->getRequest()->getControllerName());
        $this->assertSame($actionName, $this->getRequest()->getActionName());
    }

    private function usePlugin(AutoLoginBeforeDispatch $plugin): void
    {
        $this->_objectManager->addSharedInstance($plugin, AutoLoginBeforeDispatch::class);
    }

    private function getAuthSession(): AuthSession
    {
        return $this->_objectManager->get(AuthSession::class);
    }
}
