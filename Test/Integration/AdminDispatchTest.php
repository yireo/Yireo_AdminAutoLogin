<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Integration;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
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
        $this->getHttpRequest()->getServer()->set('REMOTE_ADDR', '127.0.0.1');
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
        $this->assertSame(200, $this->getHttpResponse()->getHttpResponseCode());
    }

    public function testLoginFormIsShownWhenDisabled(): void
    {
        $this->usePlugin($this->createPlugin(TestFrameworkBootstrap::ADMIN_NAME, enabled: false));
        $this->dispatch('backend/admin/dashboard/index');

        $this->assertFalse((bool)$this->getAuthSession()->isLoggedIn());
        $this->assertDispatchedTo('auth', 'login');
    }

    public function testLoginFormIsShownForDisallowedIpWithSpoofedProxyHeader(): void
    {
        $this->getHttpRequest()->getServer()->set('REMOTE_ADDR', '8.8.8.8');
        $this->getHttpRequest()->getServer()->set('HTTP_X_FORWARDED_FOR', '127.0.0.1');
        $this->usePlugin($this->createPlugin(TestFrameworkBootstrap::ADMIN_NAME));
        $this->dispatch('backend/admin/dashboard/index');

        $this->assertFalse((bool)$this->getAuthSession()->isLoggedIn());
        $this->assertDispatchedTo('auth', 'login');
    }

    private function assertDispatchedTo(string $controllerName, string $actionName): void
    {
        $request = $this->getHttpRequest();
        $this->assertSame('adminhtml', $request->getRouteName());
        $this->assertSame($controllerName, $request->getControllerName());
        $this->assertSame($actionName, $request->getActionName());
    }

    private function getHttpRequest(): HttpRequest
    {
        $request = $this->getRequest();
        if (!$request instanceof HttpRequest) {
            $this->fail('Request is no HTTP request');
        }

        return $request;
    }

    private function getHttpResponse(): HttpResponse
    {
        $response = $this->getResponse();
        if (!$response instanceof HttpResponse) {
            $this->fail('Response is no HTTP response');
        }

        return $response;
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
