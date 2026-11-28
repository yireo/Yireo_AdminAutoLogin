<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Unit\Plugin;

use Magento\Backend\App\AbstractAction;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\AdminAutoLogin\Config\Config;
use Yireo\AdminAutoLogin\Model\AutoLogin;
use Yireo\AdminAutoLogin\Plugin\AutoLoginBeforeDispatch;
use Yireo\AdminAutoLogin\Util\IpMatcher;

class AutoLoginBeforeDispatchTest extends TestCase
{
    private Config&MockObject $config;
    private AuthSession&MockObject $authSession;
    private AutoLogin&MockObject $autoLogin;

    protected function setUp(): void
    {
        $this->config = $this->createMock(Config::class);
        $this->config->method('getUsername')->willReturn('admin');
        $this->config->method('getAllowedIps')->willReturn(['127.0.0.1']);
        $this->authSession = $this->createMock(AuthSession::class);
        $this->autoLogin = $this->createMock(AutoLogin::class);
    }

    public function testLoginWhenAllConditionsAreMet(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->autoLogin->expects($this->once())->method('login')->with('admin', '127.0.0.1');

        $this->assertNull($this->dispatch($this->createRequest()));
    }

    public function testNothingHappensWhenAlreadyLoggedIn(): void
    {
        $this->authSession->method('isLoggedIn')->willReturn(true);
        $this->config->expects($this->never())->method('isEnabled');
        $this->autoLogin->expects($this->never())->method('login');

        $request = $this->createRequest();
        $request->expects($this->never())->method('getServer');
        $this->assertNull($this->dispatch($request));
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
        $this->autoLogin->expects($this->once())->method('login');

        $this->dispatch($this->createRequest('custom', 'auth'));
    }

    public function testRemoteAddressIsNotReadWhenDisabled(): void
    {
        $this->config->method('isEnabled')->willReturn(false);
        $this->autoLogin->expects($this->never())->method('login');

        $request = $this->createRequest();
        $request->expects($this->never())->method('getServer');
        $this->assertNull($this->dispatch($request));
    }

    public function testNoLoginFromDisallowedIp(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->autoLogin->expects($this->never())->method('login');

        $this->assertNull($this->dispatch($this->createRequest(server: ['REMOTE_ADDR' => '8.8.8.8'])));
    }

    public function testProxyHeadersAreIgnored(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->autoLogin->expects($this->never())->method('login');

        $request = $this->createRequest(server: [
            'REMOTE_ADDR' => '8.8.8.8',
            'HTTP_X_FORWARDED_FOR' => '127.0.0.1',
            'HTTP_X_REAL_IP' => '127.0.0.1',
            'HTTP_CLIENT_IP' => '127.0.0.1',
        ]);
        $this->assertNull($this->dispatch($request));
    }

    public function testNoLoginWithoutRemoteAddress(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->autoLogin->expects($this->never())->method('login');

        $this->assertNull($this->dispatch($this->createRequest(server: [])));
    }

    private function createRequest(
        string $routeName = 'adminhtml',
        string $controllerName = 'dashboard',
        array $server = ['REMOTE_ADDR' => '127.0.0.1']
    ): HttpRequest&MockObject {
        $request = $this->createMock(HttpRequest::class);
        $request->method('getRouteName')->willReturn($routeName);
        $request->method('getControllerName')->willReturn($controllerName);
        $request->method('getServer')->willReturnCallback(
            fn ($name = null, $default = null) => $server[$name] ?? $default
        );

        return $request;
    }

    private function dispatch(RequestInterface $request): mixed
    {
        $plugin = new AutoLoginBeforeDispatch(
            $this->config,
            new IpMatcher(),
            $this->authSession,
            $this->autoLogin
        );

        return $plugin->beforeDispatch($this->createMock(AbstractAction::class), $request);
    }
}
