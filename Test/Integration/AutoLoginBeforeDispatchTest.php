<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Integration;

use Magento\Backend\App\AbstractAction;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\State;
use Magento\Framework\Interception\DefinitionInterface;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Security\Model\AdminSessionsManager;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\User;
use Magento\User\Test\Fixture\User as UserFixture;
use PHPUnit\Framework\TestCase;
use Yireo\AdminAutoLogin\Plugin\AutoLoginBeforeDispatch;
use Yireo\AdminAutoLogin\Test\Integration\Traits\CreatesAutoLoginPlugin;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class AutoLoginBeforeDispatchTest extends TestCase
{
    use CreatesAutoLoginPlugin;

    private AuthSession $authSession;

    protected function setUp(): void
    {
        $this->authSession = Bootstrap::getObjectManager()->get(AuthSession::class);
        $this->authSession->setUser(null);
    }

    protected function tearDown(): void
    {
        $this->authSession->setUser(null);
    }

    public function testPluginRunsBeforeCoreAuthentication(): void
    {
        $pluginList = Bootstrap::getObjectManager()->get(PluginListInterface::class);
        $order = [];
        $code = '__self';
        do {
            $next = (array)$pluginList->getNext(AbstractAction::class, 'dispatch', $code);
            foreach ((array)($next[DefinitionInterface::LISTENER_BEFORE] ?? []) as $name) {
                $order[] = $name;
            }

            $code = $next[DefinitionInterface::LISTENER_AROUND] ?? null;
            if ($code) {
                $order[] = $code;
            }
        } while ($code);

        $ownPosition = array_search('Yireo_AdminAutoLogin::autoLogin', $order, true);
        $corePosition = array_search('adminAuthentication', $order, true);
        $this->assertIsInt($ownPosition);
        $this->assertIsInt($corePosition);
        $this->assertLessThan($corePosition, $ownPosition);
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testValidUserIsLoggedIn(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName()));

        $this->assertTrue((bool)$this->authSession->isLoggedIn());
        $this->assertSame((int)$user->getId(), (int)$this->authSession->getUser()->getId());

        $adminSessionsManager = Bootstrap::getObjectManager()->get(AdminSessionsManager::class);
        $this->assertTrue((bool)$adminSessionsManager->getCurrentSession()->isLoggedInStatus());
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testNoLoginOutsideDeveloperMode(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName(), mode: State::MODE_PRODUCTION));
        $this->assertNotLoggedIn();

        $this->dispatch($this->createPlugin($user->getUserName(), mode: State::MODE_DEFAULT));
        $this->assertNotLoggedIn();
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testNoLoginWithoutExplicitEnvFlag(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName(), enabled: null));
        $this->assertNotLoggedIn();

        $this->dispatch($this->createPlugin($user->getUserName(), enabled: '1'));
        $this->assertNotLoggedIn();
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testNoLoginFromDisallowedIp(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName()), server: ['REMOTE_ADDR' => '8.8.8.8']);
        $this->assertNotLoggedIn();

        $this->dispatch($this->createPlugin($user->getUserName(), allowedIps: ['10.0.0.1']));
        $this->assertNotLoggedIn();
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testNoLoginWithSpoofedProxyHeaders(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName()), server: [
            'REMOTE_ADDR' => '8.8.8.8',
            'HTTP_X_FORWARDED_FOR' => '127.0.0.1',
            'HTTP_X_REAL_IP' => '127.0.0.1',
        ]);
        $this->assertNotLoggedIn();
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testNoLoginWithoutRemoteAddress(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName()), server: []);
        $this->assertNotLoggedIn();
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testNoLoginOnAuthController(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName()), 'auth', 'logout');
        $this->assertNotLoggedIn();
    }

    public function testNoLoginForUnknownUser(): void
    {
        $this->dispatch($this->createPlugin('unknown-user-' . uniqid()));
        $this->assertNotLoggedIn();
    }

    public function testNoLoginForEmptyUsername(): void
    {
        $this->dispatch($this->createPlugin(''));
        $this->assertNotLoggedIn();
    }

    #[DataFixture(UserFixture::class, ['is_active' => 0], 'user')]
    public function testNoLoginForInactiveUser(): void
    {
        $this->dispatch($this->createPlugin($this->getFixtureUser()->getUserName()));
        $this->assertNotLoggedIn();
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testNoLoginForLockedUser(): void
    {
        $user = $this->getFixtureUser();
        Bootstrap::getObjectManager()->get(UserResource::class)->lock([(int)$user->getId()], 0, 3600);

        $this->dispatch($this->createPlugin($user->getUserName()));
        $this->assertNotLoggedIn();
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testLoginWithCommaSeparatedAllowedIps(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName(), allowedIps: '10.0.0.1, 127.0.0.1'));
        $this->assertLoggedInAs($user);
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testNoLoginWithEmptyAllowedIps(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName(), allowedIps: []));
        $this->assertNotLoggedIn();
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testLoginFromIpv6LoopbackWithDefaultAllowedIps(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName()), server: ['REMOTE_ADDR' => '::1']);
        $this->assertLoggedInAs($user);
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testLoginWithUntrimmedUsername(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin(' ' . $user->getUserName() . "\n"));
        $this->assertLoggedInAs($user);
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testLoginForUserWithExpiredLock(): void
    {
        $user = $this->getFixtureUser();
        Bootstrap::getObjectManager()->get(UserResource::class)->lock([(int)$user->getId()], 0, -86400);

        $this->dispatch($this->createPlugin($user->getUserName()));
        $this->assertLoggedInAs($user);
    }

    #[DataFixture(UserFixture::class, as: 'user')]
    #[DataFixture(UserFixture::class, as: 'other_user')]
    public function testLoggedInUserIsNotReplaced(): void
    {
        $user = $this->getFixtureUser();
        $this->dispatch($this->createPlugin($user->getUserName()));
        $this->assertLoggedInAs($user);

        $otherUser = $this->getFixtureUser('other_user');
        $this->dispatch($this->createPlugin($otherUser->getUserName()));
        $this->assertLoggedInAs($user);
    }

    private function assertLoggedInAs(User $user): void
    {
        $this->assertTrue((bool)$this->authSession->isLoggedIn());
        $this->assertSame((int)$user->getId(), (int)$this->authSession->getUser()->getId());
    }

    private function assertNotLoggedIn(): void
    {
        $this->assertFalse((bool)$this->authSession->isLoggedIn());
    }

    private function getFixtureUser(string $name = 'user'): User
    {
        $user = DataFixtureStorageManager::getStorage()->get($name);
        $this->assertInstanceOf(User::class, $user);
        return $user;
    }

    private function dispatch(
        AutoLoginBeforeDispatch $plugin,
        string $controllerName = 'dashboard',
        string $actionName = 'index',
        array $server = ['REMOTE_ADDR' => '127.0.0.1']
    ): void {
        $request = Bootstrap::getObjectManager()->create(HttpRequest::class);
        $request->getServer()->fromArray($server);
        $request->setRouteName('adminhtml');
        $request->setControllerName($controllerName);
        $request->setActionName($actionName);

        $plugin->beforeDispatch($this->createMock(AbstractAction::class), $request);
    }
}
