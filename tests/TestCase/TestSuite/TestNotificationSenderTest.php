<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\TestSuite;

use Cake\TestSuite\TestCase;
use Crustum\Notification\NotificationManager;
use Crustum\Notification\TestSuite\TestNotificationSender;
use Override;
use TestApp\Model\Entity\User;
use TestApp\Model\Table\UsersTable;
use TestApp\Notification\PostPublished;

/**
 * TestNotificationSender Test
 *
 * Tests the TestNotificationSender functionality
 *
 * @uses \Crustum\Notification\TestSuite\TestNotificationSender
 */
class TestNotificationSenderTest extends TestCase
{
    /**
     * Fixtures
     *
     * @var array<string>
     */
    #[Override]
    protected array $fixtures = [
        'plugin.Crustum/Notification.Users',
        'plugin.Crustum/Notification.Posts',
        'plugin.Crustum/Notification.Notifications',
    ];

    protected UsersTable $Users;

    /**
     * Test setup
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        TestNotificationSender::replaceAllSenders();
        TestNotificationSender::clearNotifications();
        /** @var \TestApp\Model\Table\UsersTable $usersTable */
        $usersTable = $this->getTableLocator()->get('Users');
        $this->Users = $usersTable;
    }

    /**
     * Test teardown
     *
     * @return void
     */
    protected function tearDown(): void
    {
        TestNotificationSender::clearNotifications();
        parent::tearDown();
    }

    /**
     * Test replaceAllSenders configures the sender
     *
     * @return void
     */
    public function testReplaceAllSenders(): void
    {
        TestNotificationSender::replaceAllSenders();

        $sender = NotificationManager::getSender();

        $this->assertInstanceOf(TestNotificationSender::class, $sender);
    }

    /**
     * Test send captures notification
     *
     * @return void
     */
    public function testSendCapturesNotification(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test'));

        $notifications = TestNotificationSender::getNotifications();

        $this->assertCount(1, $notifications);
        $this->assertEquals(PostPublished::class, $notifications[0]['notification_class']);
    }

    /**
     * Channels vetoed by shouldSend() are not captured.
     *
     * @return void
     */
    public function testSendFiltersChannelsVetoedByShouldSend(): void
    {
        $user = $this->Users->get(1);

        $partial = new class (1, 'Test') extends PostPublished
        {
            public function shouldSend($notifiable, string $channel): bool
            {
                return $channel !== 'database';
            }
        };
        $this->Users->notify($user, $partial);

        $notifications = TestNotificationSender::getNotifications();
        $this->assertCount(1, $notifications);
        $this->assertSame(['mail'], $notifications[0]['channels']);

        TestNotificationSender::clearNotifications();

        $vetoed = new class (1, 'Test') extends PostPublished
        {
            public function shouldSend($notifiable, string $channel): bool
            {
                return false;
            }
        };
        $this->Users->notify($user, $vetoed);

        $this->assertCount(0, TestNotificationSender::getNotifications());
    }

    /**
     * Captured locale follows notification and notifiable preference.
     *
     * @return void
     */
    public function testCaptureUsesNotificationAndPreferredLocale(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, (new PostPublished(1, 'Test'))->locale('fr'));

        $notifications = TestNotificationSender::getNotifications();
        $this->assertCount(1, $notifications);
        $this->assertSame('fr', $notifications[0]['locale']);

        TestNotificationSender::clearNotifications();

        $preferred = new class (['id' => 1]) extends User
        {
            public function preferredLocale(): string
            {
                return 'es';
            }
        };
        $preferred->setSource('Users');

        $this->Users->notify($preferred, new PostPublished(1, 'Test'));

        $notifications = TestNotificationSender::getNotifications();
        $this->assertCount(1, $notifications);
        $this->assertSame('es', $notifications[0]['locale']);
    }

    /**
     * Captured notifications carry an assigned id when the sent
     * notification had none, like the real sender assigns.
     *
     * @return void
     */
    public function testCaptureAssignsNotificationIdWhenAbsent(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test'));

        $notifications = TestNotificationSender::getNotifications();
        $this->assertCount(1, $notifications);
        $id = $notifications[0]['notification']->getId();
        $this->assertNotNull($id);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id);
    }

    /**
     * A preset notification id survives capture unchanged.
     *
     * @return void
     */
    public function testCapturePreservesPresetNotificationId(): void
    {
        $user = $this->Users->get(1);
        $notification = new PostPublished(1, 'Test');
        $notification->setId('123e4567-e89b-12d3-a456-426614174000');

        $this->Users->notify($user, $notification);

        $notifications = TestNotificationSender::getNotifications();
        $this->assertCount(1, $notifications);
        $this->assertSame('123e4567-e89b-12d3-a456-426614174000', $notifications[0]['notification']->getId());
    }

    /**
     * Queued notifications are captured as-is by default and as
     * serialize/restored copies when the simulation is enabled.
     *
     * @return void
     */
    public function testCaptureWithSerializeAndRestoreSimulation(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new QueuedRestorableNotification());

        $notifications = TestNotificationSender::getNotifications();
        $this->assertCount(1, $notifications);
        $this->assertTrue($notifications[0]['queued']);
        $this->assertSame('original', $notifications[0]['notification']->value);

        TestNotificationSender::clearNotifications();
        TestNotificationSender::serializeAndRestore();

        $this->Users->notify($user, new QueuedRestorableNotification());

        $notifications = TestNotificationSender::getNotifications();
        $this->assertCount(1, $notifications);
        $this->assertSame('original-serialized-restored', $notifications[0]['notification']->value);
    }

    /**
     * Test sendNow captures notification
     *
     * @return void
     */
    public function testSendNowCapturesNotification(): void
    {
        $user = $this->Users->get(1);

        NotificationManager::sendNow($user, new PostPublished(1, 'Test'));

        $notifications = TestNotificationSender::getNotifications();

        $this->assertCount(1, $notifications);
        $this->assertFalse($notifications[0]['queued']);
    }

    /**
     * Test clearNotifications
     *
     * @return void
     */
    public function testClearNotifications(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test'));

        $this->assertCount(1, TestNotificationSender::getNotifications());

        TestNotificationSender::clearNotifications();

        $this->assertCount(0, TestNotificationSender::getNotifications());
    }

    /**
     * Test getNotificationsFor
     *
     * @return void
     */
    public function testGetNotificationsFor(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);

        $this->Users->notify($user1, new PostPublished(1, 'Test'));
        $this->Users->notify($user2, new PostPublished(2, 'Test'));

        $user1Notifications = TestNotificationSender::getNotificationsFor($user1, PostPublished::class);
        $user2Notifications = TestNotificationSender::getNotificationsFor($user2, PostPublished::class);

        $this->assertCount(1, $user1Notifications);
        $this->assertCount(1, $user2Notifications);
    }

    /**
     * Test getNotificationsByChannel
     *
     * @return void
     */
    public function testGetNotificationsByChannel(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test'));

        $databaseNotifications = TestNotificationSender::getNotificationsByChannel('database');
        $mailNotifications = TestNotificationSender::getNotificationsByChannel('mail');

        $this->assertNotEmpty($databaseNotifications);
        $this->assertNotEmpty($mailNotifications);
    }

    /**
     * Test getNotificationsByClass
     *
     * @return void
     */
    public function testGetNotificationsByClass(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test'));
        $this->Users->notify($user, new PostPublished(2, 'Test'));

        $notifications = TestNotificationSender::getNotificationsByClass(PostPublished::class);

        $this->assertCount(2, $notifications);
    }

    /**
     * Test getOnDemandNotifications
     *
     * @return void
     */
    public function testGetOnDemandNotifications(): void
    {
        $user = $this->Users->get(1);
        $anonymous = NotificationManager::route('mail', 'admin@example.com');

        $this->Users->notify($user, new PostPublished(1, 'Test'));
        $anonymous->notify(new PostPublished(2, 'Admin Post'));

        $onDemandNotifications = TestNotificationSender::getOnDemandNotifications();

        $this->assertCount(1, $onDemandNotifications);
    }
}
