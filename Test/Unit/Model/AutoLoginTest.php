<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Unit\Model;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Security\Model\AdminSessionsManager;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yireo\AdminAutoLogin\Model\AutoLogin;

class AutoLoginTest extends TestCase
{
    private array $calls = [];

    protected function setUp(): void
    {
        $this->calls = [];
    }

    public function testValidUserIsLoggedInViaRegularLoginFlow(): void
    {
        $user = $this->createUser(['is_active' => 1]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'Admin auto-login performed',
            ['username' => 'admin', 'ip' => '127.0.0.1']
        );

        $autoLogin = $this->createAutoLogin($user, $logger);

        $this->assertTrue($autoLogin->login('admin', '127.0.0.1'));
        $this->assertSame([
            ['session', 'setUser', $user],
            ['session', 'processLogin'],
            ['adminSessionsManager', 'processLogin'],
            ['eventManager', 'backend_auth_user_login_success', ['user' => $user]],
        ], $this->calls);
    }

    public function testLoginReturnsLoggedInStateOfSession(): void
    {
        $autoLogin = $this->createAutoLogin($this->createUser(['is_active' => 1]), isLoggedIn: false);
        $this->assertFalse($autoLogin->login('admin', '127.0.0.1'));
    }

    public function testUserWithExpiredLockIsLoggedIn(): void
    {
        $user = $this->createUser(['is_active' => 1, 'lock_expires' => date('Y-m-d H:i:s', time() - 60)]);
        $this->assertTrue($this->createAutoLogin($user)->login('admin', '127.0.0.1'));
        $this->assertCount(4, $this->calls);
    }

    /**
     * @dataProvider provideInvalidUsers
     */
    #[DataProvider('provideInvalidUsers')]
    public function testInvalidUserIsNotLoggedIn(?int $userId, array $data): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'Admin auto-login skipped: user is missing, inactive or locked',
            ['username' => 'admin', 'ip' => '10.0.0.1']
        );

        $autoLogin = $this->createAutoLogin($this->createUser($data, $userId), $logger);

        $this->assertFalse($autoLogin->login('admin', '10.0.0.1'));
        $this->assertSame([], $this->calls);
    }

    public static function provideInvalidUsers(): array
    {
        return [
            'missing user' => [null, []],
            'inactive user' => [42, ['is_active' => 0]],
            'locked user' => [42, ['is_active' => 1, 'lock_expires' => date('Y-m-d H:i:s', time() + 3600)]],
            'unparsable lock' => [42, ['is_active' => 1, 'lock_expires' => 'not-a-date']],
        ];
    }

    private function createUser(array $data, ?int $userId = 42): User
    {
        $user = $this->createPartialMock(User::class, ['loadByUsername', 'getId']);
        $user->method('loadByUsername')->willReturnSelf();
        $user->method('getId')->willReturn($userId);
        $user->setData($data);

        return $user;
    }

    private function createAutoLogin(
        User $user,
        ?LoggerInterface $logger = null,
        bool $isLoggedIn = true
    ): AutoLogin {
        $userFactory = $this->createMock(UserFactory::class);
        $userFactory->method('create')->willReturn($user);

        $authSession = $this->createMock(AuthSession::class);
        $authSession->method('__call')->willReturnCallback(function (string $method, array $args) use ($authSession) {
            $this->calls[] = ['session', $method, ...$args];
            return $authSession;
        });
        $authSession->method('processLogin')->willReturnCallback(function () use ($authSession) {
            $this->calls[] = ['session', 'processLogin'];
            return $authSession;
        });
        $authSession->method('isLoggedIn')->willReturn($isLoggedIn);

        $adminSessionsManager = $this->createMock(AdminSessionsManager::class);
        $adminSessionsManager->method('processLogin')->willReturnCallback(
            function () use ($adminSessionsManager) {
                $this->calls[] = ['adminSessionsManager', 'processLogin'];
                return $adminSessionsManager;
            }
        );

        $eventManager = $this->createMock(EventManager::class);
        $eventManager->method('dispatch')->willReturnCallback(function (string $eventName, array $data = []) {
            $this->calls[] = ['eventManager', $eventName, $data];
        });

        return new AutoLogin(
            $authSession,
            $userFactory,
            $adminSessionsManager,
            $eventManager,
            $logger ?? $this->createMock(LoggerInterface::class)
        );
    }
}
