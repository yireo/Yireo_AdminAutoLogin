<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Unit\Plugin;

use Magento\Backend\App\AbstractAction;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\AdminAutoLogin\Config\Config;
use Yireo\AdminAutoLogin\Model\AutoLogin;
use Yireo\AdminAutoLogin\Plugin\AutoLoginBeforeDispatch;
use Yireo\AdminAutoLogin\Util\IpMatcher;

class AutoLoginBeforeDispatchTest extends TestCase
{
    private Config&MockObject $config;
    private RemoteAddress&MockObject $remoteAddress;
    private AuthSession&MockObject $authSession;
    private AutoLogin&MockObject $autoLogin;

    protected function setUp(): void
    {
        $this->config = $this->createMock(Config::class);
        $this->config->method('getUsername')->willReturn('admin');
        $this->config->method('getAllowedIps')->willReturn(['127.0.0.1']);
        $this->remoteAddress = $this->createMock(RemoteAddress::class);
        $this->authSession = $this->createMock(AuthSession::class);
        $this->autoLogin = $this->createMock(AutoLogin::class);
    }

    public function testLoginWhenAllConditionsAreMet(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->remoteAddress->method('getRemoteAddress')->willReturn('127.0.0.1');
        $this->autoLogin->expects($this->once())->method('login')->with('admin', '127.0.0.1');

        $this->assertNull($this->dispatch($this->createRequest()));
    }

    public function testNothingHappensWhenAlreadyLoggedIn(): void
    {
        $this->authSession->method('isLoggedIn')->willReturn(true);
        $this->config->expects($this->never())->method('isEnabled');
        $this->remoteAddress->expects($this->never())->method('getRemoteAddress');
        $this->autoLogin->expects($this->never())->method('login');

        $this->assertNull($this->dispatch($this->createRequest()));
    }

    public function testNothingHappensForNonHttpRequest(): void
    {
        $this->config->expects($this->never())->method('isEnabled');
        $this->autoLogin->expects($this->never())->method('login');

        $this->assertNull($this->dispatch($this->createMock(RequestInterface::class)));
    }

    public function testNothingHappensForAdminAuthController(): void
    {
        $this->config->expects($this->never())->method('isEnabled');
        $this->autoLogin->expects($this->never())->method('login');

        $this->assertNull($this->dispatch($this->createRequest('adminhtml', 'auth')));
    }

    public function testAuthControllerOfOtherRouteIsNotSkipped(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->remoteAddress->method('getRemoteAddress')->willReturn('127.0.0.1');
        $this->autoLogin->expects($this->once())->method('login');

        $this->dispatch($this->createRequest('custom', 'auth'));
    }

    public function testRemoteAddressIsNotReadWhenDisabled(): void
    {
        $this->config->method('isEnabled')->willReturn(false);
        $this->remoteAddress->expects($this->never())->method('getRemoteAddress');
        $this->autoLogin->expects($this->never())->method('login');

        $this->assertNull($this->dispatch($this->createRequest()));
    }

    public function testNoLoginFromDisallowedIp(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->remoteAddress->method('getRemoteAddress')->willReturn('8.8.8.8');
        $this->autoLogin->expects($this->never())->method('login');

        $this->assertNull($this->dispatch($this->createRequest()));
    }

    public function testNoLoginWithoutRemoteAddress(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->remoteAddress->method('getRemoteAddress')->willReturn(false);
        $this->autoLogin->expects($this->never())->method('login');

        $this->assertNull($this->dispatch($this->createRequest()));
    }

    private function createRequest(string $routeName = 'adminhtml', string $controllerName = 'dashboard'): HttpRequest
    {
        $request = $this->createMock(HttpRequest::class);
        $request->method('getRouteName')->willReturn($routeName);
        $request->method('getControllerName')->willReturn($controllerName);

        return $request;
    }

    private function dispatch(RequestInterface $request): mixed
    {
        $plugin = new AutoLoginBeforeDispatch(
            $this->config,
            new IpMatcher(),
            $this->remoteAddress,
            $this->authSession,
            $this->autoLogin
        );

        return $plugin->beforeDispatch($this->createMock(AbstractAction::class), $request);
    }
}
