<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Integration\Model;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\Acl;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Security\Model\AdminSessionsManager;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Model\User;
use Magento\User\Test\Fixture\User as UserFixture;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yireo\AdminAutoLogin\Model\AutoLogin;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class AutoLoginTest extends TestCase
{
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

    #[DataFixture(UserFixture::class, as: 'user')]
    public function testLoginFollowsRegularLoginFlow(): void
    {
        $user = DataFixtureStorageManager::getStorage()->get('user');
        $this->assertInstanceOf(User::class, $user);
        $userId = (int)$user->getId();

        $eventManager = $this->createMock(EventManager::class);
        $eventManager->expects($this->once())->method('dispatch')->with(
            'backend_auth_user_login_success',
            $this->callback(fn (array $data) => (int)$data['user']->getId() === $userId)
        );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'Admin auto-login performed',
            ['username' => $user->getUserName(), 'ip' => '127.0.0.1']
        );

        $objectManager = Bootstrap::getObjectManager();
        $adminSessionsManager = $objectManager->create(AdminSessionsManager::class);
        $autoLogin = $objectManager->create(AutoLogin::class, [
            'adminSessionsManager' => $adminSessionsManager,
            'eventManager' => $eventManager,
            'logger' => $logger,
        ]);

        $this->assertTrue($autoLogin->login($user->getUserName(), '127.0.0.1'));
        $this->assertSame($userId, (int)$this->authSession->getUser()->getId());
        $this->assertInstanceOf(Acl::class, $this->authSession->getAcl());
        $this->assertTrue($this->authSession->isFirstPageAfterLogin());

        $adminSession = $adminSessionsManager->getCurrentSession();
        $this->assertSame($userId, (int)$adminSession->getUserId());
        $this->assertTrue((bool)$adminSession->isLoggedInStatus());
    }

    public function testLoginOfUnknownUserLogsWarning(): void
    {
        $username = 'unknown-user-' . uniqid();
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'Admin auto-login skipped: user is missing, inactive or locked',
            ['username' => $username, 'ip' => '127.0.0.1']
        );

        $autoLogin = Bootstrap::getObjectManager()->create(AutoLogin::class, ['logger' => $logger]);

        $this->assertFalse($autoLogin->login($username, '127.0.0.1'));
        $this->assertFalse((bool)$this->authSession->isLoggedIn());
    }
}
