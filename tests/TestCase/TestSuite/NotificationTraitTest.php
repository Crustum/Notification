<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\TestSuite;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use Crustum\Notification\NotificationManager;
use Crustum\Notification\Test\TestCase\Channel\CompositeOwnerTable;
use Crustum\Notification\TestSuite\NotificationTrait;
use Crustum\Notification\TestSuite\TestNotificationSender;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\AssertionFailedError;
use RuntimeException;
use Stringable;
use TestApp\Model\Entity\User;
use TestApp\Model\Table\UsersTable;
use TestApp\Notification\AdminAlert;
use TestApp\Notification\PostPublished;
use TestApp\Notification\UserRegistered;

/**
 * NotificationTrait Test
 *
 * Tests all assertion methods provided by NotificationTrait
 *
 * @uses \Crustum\Notification\TestSuite\NotificationTrait
 */
class NotificationTraitTest extends TestCase
{
    use NotificationTrait;

    protected UsersTable $Users;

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

    /**
     * Test setup
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        /** @var \TestApp\Model\Table\UsersTable $usersTable */
        $usersTable = $this->getTableLocator()->get('Users');
        $this->Users = $usersTable;
    }

    /**
     * Test assertNotificationSent
     *
     * @return void
     */
    public function testAssertNotificationSent(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test Post'));

        $this->assertNotificationSent(PostPublished::class);
    }

    /**
     * Test assertNotificationNotSent
     *
     * @return void
     */
    public function testAssertNotificationNotSent(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test Post'));

        $this->assertNotificationNotSent(UserRegistered::class);
    }

    /**
     * Test assertNotificationCount
     *
     * @return void
     */
    public function testAssertNotificationCount(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);

        $this->Users->notify($user1, new PostPublished(1, 'Test Post'));
        $this->Users->notify($user2, new PostPublished(2, 'Another Post'));
        $this->Users->notify($user1, new AdminAlert('Alert Message'));

        $this->assertNotificationCount(3);
    }

    /**
     * Test assertNoNotificationsSent
     *
     * @return void
     */
    public function testAssertNoNotificationsSent(): void
    {
        $this->assertNoNotificationsSent();
    }

    /**
     * Test assertNotificationSentTo
     *
     * @return void
     */
    public function testAssertNotificationSentTo(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);

        $this->Users->notify($user1, new PostPublished(1, 'Test Post'));
        $this->Users->notify($user2, new AdminAlert('Alert'));

        $this->assertNotificationSentTo($user1, PostPublished::class);
        $this->assertNotificationSentTo($user2, AdminAlert::class);
    }

    /**
     * Test assertNotificationNotSentTo
     *
     * @return void
     */
    public function testAssertNotificationNotSentTo(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);

        $this->Users->notify($user1, new PostPublished(1, 'Test Post'));

        $this->assertNotificationNotSentTo($user2, PostPublished::class);
        $this->assertNotificationNotSentTo($user1, AdminAlert::class);
    }

    /**
     * Test assertNotificationSentTo with expected data
     *
     * Covers the `assertSentTo` data-array form: all specified
     * properties must match with strict equality.
     *
     * @return void
     */
    public function testAssertNotificationSentToWithExpectedData(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test Post'));

        $this->assertNotificationSentTo($user, PostPublished::class, '', [
            'post_id' => 1,
            'post_title' => 'Test Post',
        ]);
    }

    /**
     * Test assertNotificationNotSentTo with expected data
     *
     * @return void
     */
    public function testAssertNotificationNotSentToWithExpectedData(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test Post'));

        $this->assertNotificationNotSentTo($user, PostPublished::class, '', [
            'post_id' => 999,
        ]);
        $this->assertNotificationNotSentTo($user, PostPublished::class, '', [
            'missing_key' => 'value',
        ]);
    }

    /**
     * Test assertOnDemandNotificationSent with expected data
     *
     * @return void
     */
    public function testAssertOnDemandNotificationSentWithExpectedData(): void
    {
        $anonymous = NotificationManager::route('mail', 'admin@example.com');

        $anonymous->notify(new AdminAlert('Server Alert', 'critical'));

        $this->assertOnDemandNotificationSent(AdminAlert::class, '', [
            'message' => 'Server Alert',
            'level' => 'critical',
        ]);
        $this->assertNotificationSentTo($anonymous, AdminAlert::class, '', [
            'level' => 'critical',
        ]);
    }

    /**
     * Test assertNotificationSentToChannel
     *
     * @return void
     */
    public function testAssertNotificationSentToChannel(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test Post'));

        $this->assertNotificationSentToChannel('database', PostPublished::class);
        $this->assertNotificationSentToChannel('mail', PostPublished::class);
    }

    /**
     * Test assertOnDemandNotificationSent
     *
     * @return void
     */
    public function testAssertOnDemandNotificationSent(): void
    {
        $anonymous = NotificationManager::route('mail', 'admin@example.com');

        $anonymous->notify(new AdminAlert('Server Alert', 'critical'));

        $this->assertOnDemandNotificationSent(AdminAlert::class);
        $this->assertNotificationSentTo($anonymous, AdminAlert::class);
    }

    /**
     * Test assertNotificationSentTimes
     *
     * @return void
     */
    public function testAssertNotificationSentTimes(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);

        $this->Users->notify($user1, new PostPublished(1, 'First Post'));
        $this->Users->notify($user2, new PostPublished(2, 'Second Post'));
        $this->Users->notify($user1, new PostPublished(3, 'Third Post'));

        $this->assertNotificationSentTimes(PostPublished::class, 3);
        $this->assertNotificationSentTimes(AdminAlert::class, 0);
    }

    /**
     * Test assertNotificationSentToTimes
     *
     * @return void
     */
    public function testAssertNotificationSentToTimes(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'First Post'));
        $this->Users->notify($user, new PostPublished(2, 'Second Post'));
        $this->Users->notify($user, new AdminAlert('Alert'));

        $this->assertNotificationSentToTimes($user, PostPublished::class, 2);
        $this->assertNotificationSentToTimes($user, AdminAlert::class, 1);
    }

    /**
     * Protected notification properties are simply not readable data:
     * matching must fail cleanly instead of crashing on access.
     *
     * @return void
     */
    public function testProtectedPropertyDataMismatchFailsCleanly(): void
    {
        $user = $this->Users->get(1);
        $this->Users->notify($user, new PostPublished(1, 'Test Post'));

        $this->assertNotificationNotSentTo($user, PostPublished::class, '', ['postId' => 1]);

        $thrown = null;
        try {
            $this->assertNotificationDataContains(PostPublished::class, 'postId', 1);
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown, 'Protected postId must not be readable as notification data');
    }

    /**
     * A notification whose toArray() throws must degrade to a clean
     * data mismatch instead of crashing the assertion.
     *
     * @return void
     */
    public function testThrowingToArrayDataMismatchFailsCleanly(): void
    {
        $throwing = new class (1, 'Test') extends PostPublished
        {
            /**
             * @param mixed $notifiable Notifiable entity
             * @return array<string, mixed>
             */
            public function toArray($notifiable): array
            {
                throw new RuntimeException('toArray unavailable');
            }
        };

        $user = $this->Users->get(1);
        $this->Users->notify($user, $throwing);

        $this->assertNotificationNotSentTo($user, $throwing::class, '', ['post_id' => 1]);

        $thrown = null;
        try {
            $this->assertNotificationDataContains($throwing::class, 'post_id', 1);
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown, 'Throwing toArray() must fail as a mismatch, not crash');
    }

    /**
     * Test assertNotificationDataContains
     *
     * @return void
     */
    public function testAssertNotificationDataContains(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(123, 'My Great Post'));

        $this->assertNotificationDataContains(PostPublished::class, 'post_id', 123);
        $this->assertNotificationDataContains(PostPublished::class, 'post_title', 'My Great Post');
    }

    /**
     * Entity values in data-contains assertions compare by class, source
     * and primary key — the same rule as expected-data matching — not by
     * object identity.
     *
     * @return void
     */
    public function testAssertNotificationDataContainsMatchesEntityValues(): void
    {
        $owner = new Entity(['id' => 1]);
        $owner->setSource('Users');
        $expectedOwner = new Entity(['id' => 1]);
        $expectedOwner->setSource('Users');

        $withOwner = new class ($owner) extends PostPublished
        {
            public function __construct(
                private readonly EntityInterface $owner,
            ) {
                parent::__construct(1, 'Test');
            }

            /**
             * @param mixed $notifiable Notifiable entity
             * @return array<string, mixed>
             */
            public function toArray($notifiable): array
            {
                return ['owner' => $this->owner];
            }
        };

        $user = $this->Users->get(1);
        $this->Users->notify($user, $withOwner);

        $this->assertNotificationDataContains($withOwner::class, 'owner', $expectedOwner);
    }

    /**
     * Data-contains uses one resolution rule across assertions:
     * toArray() wins over a public property, and null values match null.
     *
     * @return void
     */
    public function testAssertNotificationDataContainsUsesSingleResolutionRule(): void
    {
        $precedence = new class (1, 'Test') extends PostPublished
        {
            public string $mode = 'property';

            /**
             * @param mixed $notifiable Notifiable entity
             * @return array<string, mixed>
             */
            public function toArray($notifiable): array
            {
                return ['mode' => 'array', 'nullable' => null];
            }
        };

        $user = $this->Users->get(1);
        $this->Users->notify($user, $precedence);

        $this->assertNotificationDataContains($precedence::class, 'mode', 'array');
        $this->assertNotificationDataContains($precedence::class, 'nullable', null);

        $thrown = null;
        try {
            $this->assertNotificationDataContains($precedence::class, 'mode', 'property');
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown, 'toArray() value must win over the public property');
    }

    /**
     * Expected data may be passed as the third argument, while the
     * string message form keeps working.
     *
     * @return void
     */
    public function testAssertNotificationSentToWithDataAsThirdArgument(): void
    {
        $user = $this->Users->get(1);
        $this->Users->notify($user, new PostPublished(5, 'Five'));

        $this->assertNotificationSentTo($user, PostPublished::class, ['post_id' => 5]);
        $this->assertNotificationSentTo($user, PostPublished::class, 'custom message', ['post_id' => 5]);
        $this->assertNotificationNotSentTo($user, PostPublished::class, ['post_id' => 999]);
    }

    /**
     * Index-based assertions match the capture at the given position.
     *
     * @return void
     */
    public function testAssertNotificationSentAt(): void
    {
        $user = $this->Users->get(1);
        $this->Users->notify($user, new PostPublished(1, 'First'));
        $this->Users->notify($user, new AdminAlert('Second'));

        $this->assertNotificationSentAt(0, PostPublished::class);
        $this->assertNotificationSentAt(1, AdminAlert::class);

        $thrown = null;
        try {
            $this->assertNotificationSentAt(1, PostPublished::class);
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);

        $thrown = null;
        try {
            $this->assertNotificationSentAt(5, PostPublished::class);
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);
    }

    /**
     * Index-based sent-to assertions combine position, notifiable and data.
     *
     * @return void
     */
    public function testAssertNotificationSentToAt(): void
    {
        $user = $this->Users->get(1);
        $this->Users->notify($user, new PostPublished(1, 'First'));
        $this->Users->notify($user, new AdminAlert('Second'));

        $this->assertNotificationSentToAt(0, $user, PostPublished::class);
        $this->assertNotificationSentToAt(1, $user, AdminAlert::class, '', ['message' => 'Second']);

        $thrown = null;
        try {
            $this->assertNotificationSentToAt(0, $user, AdminAlert::class);
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);
    }

    /**
     * UUID string primary keys match across distinct entity instances.
     *
     * @return void
     */
    public function testAssertNotificationSentToWithUuidStringKey(): void
    {
        $uuid = '123e4567-e89b-12d3-a456-426614174000';
        $first = new Entity(['id' => $uuid]);
        $first->setSource('Users');
        $second = new Entity(['id' => $uuid]);
        $second->setSource('Users');

        NotificationManager::sendNow($first, new PostPublished(1, 'Uuid'));

        $this->assertNotificationSentTo($second, PostPublished::class);
        $notifications = $this->getNotifications();
        $this->assertSame($uuid, $notifications[0]['notifiable_id']);
    }

    /**
     * Stringable primary key values match across distinct instances
     * carrying the same string representation.
     *
     * @return void
     */
    public function testAssertNotificationSentToWithStringableKey(): void
    {
        $makeKey = static fn(string $value): object => new readonly class ($value) implements Stringable {
            public function __construct(
                private string $value,
            ) {
            }

            public function __toString(): string
            {
                return $this->value;
            }
        };

        $first = new Entity(['id' => $makeKey('stringable-key-1')]);
        $first->setSource('Users');
        $second = new Entity(['id' => $makeKey('stringable-key-1')]);
        $second->setSource('Users');

        NotificationManager::sendNow($first, new PostPublished(1, 'Stringable'));

        $this->assertNotificationSentTo($second, PostPublished::class);
        $notifications = $this->getNotifications();
        $this->assertSame('stringable-key-1', $notifications[0]['notifiable_id']);
    }

    /**
     * Failure messages name the expected notification and the actual counts.
     *
     * @return void
     */
    public function testFailureMessagesIncludeExpectedAndActualDetails(): void
    {
        $user = $this->Users->get(1);
        $this->Users->notify($user, new PostPublished(7, 'Lucky'));

        $messages = ['times' => '', 'count' => '', 'sent' => '', 'data' => ''];
        try {
            $this->assertNotificationSentTimes(PostPublished::class, 2);
        } catch (AssertionFailedError $e) {
            $messages['times'] = $e->getMessage();
        }
        try {
            $this->assertNotificationCount(3);
        } catch (AssertionFailedError $e) {
            $messages['count'] = $e->getMessage();
        }
        try {
            $this->assertNotificationSent(AdminAlert::class);
        } catch (AssertionFailedError $e) {
            $messages['sent'] = $e->getMessage();
        }
        try {
            $this->assertNotificationDataContains(PostPublished::class, 'post_id', 999);
        } catch (AssertionFailedError $e) {
            $messages['data'] = $e->getMessage();
        }

        $this->assertStringContainsString(PostPublished::class, $messages['times']);
        $this->assertStringContainsString('actual: 1', $messages['times']);
        $this->assertStringContainsString('actual: 1', $messages['count']);
        $this->assertStringContainsString(AdminAlert::class, $messages['sent']);
        $this->assertStringContainsString('post_id', $messages['data']);
        $this->assertStringContainsString('999', $messages['data']);
    }

    /**
     * Sent-to failures identify the expected notifiable.
     *
     * @return void
     */
    public function testSentToFailureMessageIdentifiesNotifiable(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);
        $this->Users->notify($user1, new PostPublished(7, 'Lucky'));

        $message = '';
        try {
            $this->assertNotificationSentTo($user2, PostPublished::class);
        } catch (AssertionFailedError $e) {
            $message = $e->getMessage();
        }

        $this->assertStringContainsString(PostPublished::class, $message);
        $this->assertStringContainsString('#2', $message);
    }

    /**
     * A closure truth test receives the captured notification and the
     * notifiable it was sent to.
     *
     * @return void
     */
    public function testAssertNotificationSentToWithClosureTruthTest(): void
    {
        $user = $this->Users->get(1);
        $this->Users->notify($user, new PostPublished(7, 'Lucky'));

        $this->assertNotificationSentTo(
            $user,
            PostPublished::class,
            function (PostPublished $notification, $notifiable): bool {
                return $notification->toArray($notifiable)['post_id'] === 7;
            },
        );
        $this->assertNotificationSentToAt(
            0,
            $user,
            PostPublished::class,
            fn(PostPublished $notification): bool => $notification->toArray($user)['post_id'] === 7,
        );

        $thrown = null;
        try {
            $this->assertNotificationSentTo(
                $user,
                PostPublished::class,
                fn(PostPublished $notification): bool => $notification->toArray($user)['post_id'] === 999,
            );
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);
    }

    /**
     * The not-sent variant negates the closure truth test.
     *
     * @return void
     */
    public function testAssertNotificationNotSentToWithClosureTruthTest(): void
    {
        $user = $this->Users->get(1);
        $this->Users->notify($user, new PostPublished(7, 'Lucky'));

        $this->assertNotificationNotSentTo(
            $user,
            PostPublished::class,
            fn(PostPublished $notification): bool => $notification->toArray($user)['post_id'] === 999,
        );

        $thrown = null;
        try {
            $this->assertNotificationNotSentTo(
                $user,
                PostPublished::class,
                fn(PostPublished $notification): bool => $notification->toArray($user)['post_id'] === 7,
            );
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);
    }

    /**
     * On-demand assertions accept a closure truth test over anonymous captures.
     *
     * @return void
     */
    public function testAssertOnDemandNotificationSentWithClosureTruthTest(): void
    {
        $anonymous = NotificationManager::route('mail', 'admin@example.com');
        $anonymous->notify(new AdminAlert('Server Alert', 'critical'));

        $this->assertOnDemandNotificationSent(
            AdminAlert::class,
            fn(AdminAlert $notification): bool => $notification->toArray($anonymous)['message'] === 'Server Alert',
        );
    }

    /**
     * Test getNotifications
     *
     * @return void
     */
    public function testGetNotifications(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test Post'));
        $this->Users->notify($user, new AdminAlert('Alert'));

        $notifications = $this->getNotifications();

        $this->assertCount(2, $notifications);
        $this->assertEquals(PostPublished::class, $notifications[0]['notification_class']);
        $this->assertEquals(AdminAlert::class, $notifications[1]['notification_class']);
    }

    /**
     * Test getNotificationsByClass
     *
     * @return void
     */
    public function testGetNotificationsByClass(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);

        $this->Users->notify($user1, new PostPublished(1, 'First'));
        $this->Users->notify($user2, new PostPublished(2, 'Second'));
        $this->Users->notify($user1, new AdminAlert('Alert'));

        $postNotifications = $this->getNotificationsByClass(PostPublished::class);
        $alertNotifications = $this->getNotificationsByClass(AdminAlert::class);

        $this->assertCount(2, $postNotifications);
        $this->assertCount(1, $alertNotifications);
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

        $this->Users->notify($user1, new PostPublished(1, 'First'));
        $this->Users->notify($user1, new PostPublished(2, 'Second'));
        $this->Users->notify($user2, new PostPublished(3, 'Third'));

        $user1Notifications = $this->getNotificationsFor($user1, PostPublished::class);
        $user2Notifications = $this->getNotificationsFor($user2, PostPublished::class);

        $this->assertCount(2, $user1Notifications);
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

        $this->Users->notify($user, new PostPublished(1, 'Post'));
        $this->Users->notify($user, new AdminAlert('Alert'));

        $databaseNotifications = $this->getNotificationsByChannel('database');
        $mailNotifications = $this->getNotificationsByChannel('mail');

        $this->assertCount(2, $databaseNotifications);
        $this->assertCount(1, $mailNotifications);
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

        $this->Users->notify($user, new PostPublished(1, 'Post'));
        $anonymous->notify(new AdminAlert('Server Down', 'critical'));

        $onDemandNotifications = $this->getOnDemandNotifications();

        $this->assertCount(1, $onDemandNotifications);
        $firstNotification = array_first($onDemandNotifications);
        $this->assertNotNull($firstNotification);
        $this->assertArrayHasKey('notification_class', $firstNotification);
        $this->assertEquals(AdminAlert::class, $firstNotification['notification_class']);
    }

    /**
     * Test multiple notifications to same user
     *
     * @return void
     */
    public function testMultipleNotificationsToSameUser(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'First Post'));
        $this->Users->notify($user, new PostPublished(2, 'Second Post'));
        $this->Users->notify($user, new PostPublished(3, 'Third Post'));

        $this->assertNotificationSentToTimes($user, PostPublished::class, 3);
        $this->assertNotificationCount(3);
    }

    /**
     * Test notifications to multiple users
     *
     * @return void
     */
    public function testNotificationsToMultipleUsers(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);
        $user3 = $this->Users->get(3);

        $this->Users->notify($user1, new PostPublished(1, 'Post'));
        $this->Users->notify($user2, new PostPublished(2, 'Post'));
        $this->Users->notify($user3, new PostPublished(3, 'Post'));

        $this->assertNotificationSentTo($user1, PostPublished::class);
        $this->assertNotificationSentTo($user2, PostPublished::class);
        $this->assertNotificationSentTo($user3, PostPublished::class);
        $this->assertNotificationCount(3);
    }

    /**
     * Test notification with sendNow
     *
     * @return void
     */
    public function testNotificationWithSendNow(): void
    {
        $user = $this->Users->get(1);

        NotificationManager::sendNow($user, new PostPublished(1, 'Test Post'));

        $this->assertNotificationSentTo($user, PostPublished::class);
        $this->assertNotificationCount(1);
    }

    /**
     * Test notification with specific channels in sendNow
     *
     * @return void
     */
    public function testNotificationWithSpecificChannels(): void
    {
        $user = $this->Users->get(1);

        NotificationManager::sendNow($user, new PostPublished(1, 'Test Post'), ['database']);

        $notifications = $this->getNotifications();
        $this->assertCount(1, $notifications);
        $this->assertEquals(['database'], $notifications[0]['channels']);
    }

    /**
     * Test notification metadata
     *
     * @return void
     */
    public function testNotificationMetadata(): void
    {
        $user = $this->Users->get(1);

        $this->Users->notify($user, new PostPublished(1, 'Test Post'));

        $notifications = $this->getNotifications();
        $notification = $notifications[0];

        $this->assertEquals(User::class, $notification['notifiable_class']);
        $this->assertEquals('1', $notification['notifiable_id']);
        $this->assertEquals(PostPublished::class, $notification['notification_class']);
        $this->assertIsArray($notification['channels']);
        $this->assertContains('database', $notification['channels']);
        $this->assertContains('mail', $notification['channels']);
        $this->assertIsBool($notification['queued']);
        $this->assertIsInt($notification['timestamp']);
    }

    /**
     * Composite primary keys are matched in full, not truncated to the
     * first component: owners sharing `tenant_id` must not collide.
     *
     * @return void
     */
    public function testCompositePrimaryKeyIdentityIsNotTruncated(): void
    {
        $locator = $this->getTableLocator();
        $locator->remove('CompositeOwners');
        $locator->setConfig('CompositeOwners', [
            'className' => CompositeOwnerTable::class,
        ]);

        try {
            $first = new Entity(['tenant_id' => 7, 'id' => 9]);
            $first->setSource('CompositeOwners');
            $second = new Entity(['tenant_id' => 7, 'id' => 10]);
            $second->setSource('CompositeOwners');

            NotificationManager::sendNow($first, new PostPublished(1, 'Test'));

            $this->assertCount(1, $this->getNotificationsFor($first, PostPublished::class));
            $this->assertCount(0, $this->getNotificationsFor($second, PostPublished::class));
            $this->assertNotificationSentTo($first, PostPublished::class);

            $thrown = null;
            try {
                $this->assertNotificationSentTo($second, PostPublished::class);
            } catch (AssertionFailedError $e) {
                $thrown = $e;
            }
            $this->assertNotNull($thrown, 'Notification to (7, 9) must not match notifiable (7, 10)');
        } finally {
            $locator->remove('CompositeOwners');
        }
    }

    /**
     * Expected entity values in notification data also compare composite
     * primary keys in full.
     *
     * @return void
     */
    public function testCompositePrimaryKeyInExpectedEntityData(): void
    {
        $locator = $this->getTableLocator();
        $locator->remove('CompositeOwners');
        $locator->setConfig('CompositeOwners', [
            'className' => CompositeOwnerTable::class,
        ]);

        try {
            $first = new Entity(['tenant_id' => 7, 'id' => 9]);
            $first->setSource('CompositeOwners');
            $second = new Entity(['tenant_id' => 7, 'id' => 10]);
            $second->setSource('CompositeOwners');

            $withOwner = new class ($first) extends PostPublished
            {
                public function __construct(
                    private readonly EntityInterface $owner,
                ) {
                    parent::__construct(1, 'Test');
                }

                /**
                 * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
                 * @return array<string, mixed>
                 */
                public function toArray($notifiable): array
                {
                    return ['owner' => $this->owner];
                }
            };

            NotificationManager::sendNow($first, $withOwner);

            $this->assertNotificationSentTo($first, $withOwner::class, '', ['owner' => $first]);

            $thrown = null;
            try {
                $this->assertNotificationSentTo($first, $withOwner::class, '', ['owner' => $second]);
            } catch (AssertionFailedError $e) {
                $thrown = $e;
            }
            $this->assertNotNull($thrown, 'Owner (7, 10) must not match expected data owner (7, 9)');
        } finally {
            $locator->remove('CompositeOwners');
        }
    }

    /**
     * assertNothingSentTo passes for untouched notifiables and fails
     * when anything was sent to the notifiable.
     *
     * @return void
     */
    public function testAssertNothingSentTo(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);

        $this->Users->notify($user1, new PostPublished(1, 'Test Post'));

        $this->assertNothingSentTo($user2);

        $thrown = null;
        try {
            $this->assertNothingSentTo($user1);
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);
    }

    /**
     * Once shortcuts require exactly one matching send.
     *
     * @return void
     */
    public function testAssertSentOnceShortcuts(): void
    {
        $user = $this->Users->get(1);
        $this->Users->notify($user, new PostPublished(1, 'Test Post'));

        $this->assertNotificationSentOnce(PostPublished::class);
        $this->assertNotificationSentToOnce($user, PostPublished::class);

        $this->Users->notify($user, new PostPublished(2, 'Second Post'));

        $thrown = null;
        try {
            $this->assertNotificationSentOnce(PostPublished::class);
        } catch (AssertionFailedError $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);
    }

    /**
     * On-demand times and once assertions count anonymous captures.
     *
     * @return void
     */
    public function testAssertOnDemandTimesAndOnce(): void
    {
        $anonymous = NotificationManager::route('mail', 'admin@example.com');

        $anonymous->notify(new AdminAlert('One'));
        $this->assertOnDemandNotificationSentOnce(AdminAlert::class);

        $anonymous->notify(new AdminAlert('Two'));
        $this->assertOnDemandNotificationSentTimes(AdminAlert::class, 2);
    }

    /**
     * Array notifiables are supported by the sent-to assertions, and an
     * empty array is rejected explicitly.
     *
     * @return void
     */
    public function testAssertNotificationSentToWithArrayNotifiables(): void
    {
        $user1 = $this->Users->get(1);
        $user2 = $this->Users->get(2);
        $user3 = $this->Users->get(3);

        $this->Users->notify($user1, new PostPublished(1, 'First'));
        $this->Users->notify($user2, new PostPublished(2, 'Second'));

        $this->assertNotificationSentTo([$user1, $user2], PostPublished::class);
        $this->assertNotificationSentToTimes([$user1, $user2], PostPublished::class, 2);
        $this->assertNotificationNotSentTo([$user3], PostPublished::class);
        $this->assertNothingSentTo([$user3]);

        $thrown = null;
        try {
            $this->assertNotificationSentTo([], PostPublished::class);
        } catch (InvalidArgumentException $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);
        $this->assertStringContainsString('No notifiable given', $thrown->getMessage());
    }

    /**
     * Sent notification instances can be fetched and probed directly.
     *
     * @return void
     */
    public function testGetSentNotificationsAndHasSentNotification(): void
    {
        $user = $this->Users->get(1);
        $this->Users->notify($user, new PostPublished(7, 'Lucky'));

        $sent = $this->getSentNotifications(PostPublished::class);
        $this->assertCount(1, $sent);
        $this->assertInstanceOf(PostPublished::class, $sent[0]);

        $this->assertTrue($this->hasSentNotification(PostPublished::class));
        $this->assertTrue($this->hasSentNotification(PostPublished::class, ['post_id' => 7]));
        $this->assertFalse($this->hasSentNotification(PostPublished::class, ['post_id' => 999]));
        $this->assertFalse($this->hasSentNotification(AdminAlert::class));

        TestNotificationSender::clearNotifications();
    }
}
