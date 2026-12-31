<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\I18n\I18n;
use Cake\ORM\Entity;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\Queue\QueueManager;
use Cake\Queue\TestSuite\QueueTrait as TestQueueTrait;
use Cake\Queue\TestSuite\TestQueueClient;
use Cake\TestSuite\TestCase;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Channel\ChannelInterface;
use Crustum\Notification\Channel\MailChannel;
use Crustum\Notification\DtoNotificationInterface;
use Crustum\Notification\Event\NotificationSendingEvent;
use Crustum\Notification\Job\SendQueuedNotificationJob;
use Crustum\Notification\Model\Entity\Notification as NotificationEntity;
use Crustum\Notification\Notification;
use Crustum\Notification\NotificationManager;
use Crustum\Notification\NotificationSender;
use Crustum\Notification\ShouldQueueInterface;
use Crustum\Notification\Test\TestCase\Channel\CompositeOwnerTable;
use InvalidArgumentException;
use Override;
use ReflectionClass;
use RuntimeException;
use Throwable;

/**
 * NotificationSender Test Case
 *
 * Tests the notification sending logic and event dispatching
 */
class NotificationSenderTest extends TestCase
{
    use TestQueueTrait;

    /**
     * Fixtures to load
     *
     * @var array<string>
     */
    #[Override]
    protected array $fixtures = [
        'plugin.Crustum/Notification.Notifications',
        'plugin.Crustum/Notification.Users',
    ];

    /**
     * Set up test case
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (NotificationManager::getRegistry()->has('database')) {
            NotificationManager::drop('database');
        }

        NotificationManager::setConfig('database', [
            'className' => 'Crustum/Notification.Database',
        ]);

        if (QueueManager::getConfig('default') === null) {
            QueueManager::setConfig('default', [
                'url' => 'null:',
            ]);
        }

        if (QueueManager::getConfig('redis') === null) {
            QueueManager::setConfig('redis', [
                'url' => 'null:',
            ]);
        }

        if (QueueManager::getConfig('sync') === null) {
            QueueManager::setConfig('sync', [
                'url' => 'null:',
            ]);
        }

        TestQueueClient::replaceAllClients();
        TestQueueClient::clearQueuedJobs();
        TestNotificationWithAfterSending::reset();
    }

    /**
     * Tear down test case
     *
     * @return void
     */
    protected function tearDown(): void
    {
        NotificationManager::drop('database');
        NotificationManager::getRegistry()->reset();
        NotificationManager::resetSender();
        TestQueueClient::clearQueuedJobs();

        parent::tearDown();
    }

    /**
     * Test that sendNow sends notification through channel
     *
     * @return void
     */
    public function testSendNowSendsNotification(): void
    {
        $sender = new NotificationSender();
        $notification = new TestDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->sendNow($entity, $notification);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $saved = $notificationsTable->find()
            ->where(['type' => TestDatabaseNotification::class])
            ->first();

        $this->assertInstanceOf(NotificationEntity::class, $saved);
        $this->assertEquals('Users', $saved->model);
        $this->assertEquals('1', $saved->foreign_key);
        $this->assertEquals(['message' => 'Test message'], $saved->data);
    }

    /**
     * Entity getter form of the preferred locale is honoured.
     *
     * @return void
     */
    public function testSendNowUsesEntityGetPreferredLocale(): void
    {
        $sender = new NotificationSender();

        $entity = new class (['id' => 1]) extends Entity
        {
            public function getPreferredLocale(): string
            {
                return 'es';
            }
        };
        $entity->setSource('Users');

        $capturedLocale = null;
        $sender->getEventManager()->on('Model.Notification.sending', function () use (&$capturedLocale): void {
            $capturedLocale = I18n::getLocale();
        });

        $sender->sendNow($entity, new TestDatabaseNotification());

        $this->assertSame('es', $capturedLocale);
    }

    /**
     * Notification locale wins over the notifiable preference.
     *
     * @return void
     */
    public function testSendNowNotificationLocaleWinsOverPreferredLocale(): void
    {
        $sender = new NotificationSender();

        $entity = new class (['id' => 1]) extends Entity
        {
            public function preferredLocale(): string
            {
                return 'es';
            }
        };
        $entity->setSource('Users');

        $capturedLocale = null;
        $sender->getEventManager()->on('Model.Notification.sending', function () use (&$capturedLocale): void {
            $capturedLocale = I18n::getLocale();
        });

        $sender->sendNow($entity, (new TestDatabaseNotification())->locale('fr'));

        $this->assertSame('fr', $capturedLocale);
    }

    /**
     * Each notifiable is sent in its own preferred locale.
     *
     * @return void
     */
    public function testSendNowUsesPerRecipientLocales(): void
    {
        $sender = new NotificationSender();

        $makeEntity = function (int $id, string $locale): Entity {
            $entity = new class (['id' => $id], $locale) extends Entity
            {
                /**
                 * @param array<string, mixed> $props Entity properties
                 */
                public function __construct(array $props, private string $preferred)
                {
                    parent::__construct($props);
                }

                public function preferredLocale(): string
                {
                    return $this->preferred;
                }
            };
            $entity->setSource('Users');

            return $entity;
        };

        $capturedLocales = [];
        $sender->getEventManager()->on('Model.Notification.sending', function () use (&$capturedLocales): void {
            $capturedLocales[] = I18n::getLocale();
        });

        $sender->sendNow([$makeEntity(1, 'es'), $makeEntity(2, 'fr')], new TestDatabaseNotification());

        $this->assertSame(['es', 'fr'], $capturedLocales);
    }

    /**
     * Anonymous notifiables are skipped silently for the database channel.
     *
     * @return void
     */
    public function testSendNowSkipsDatabaseChannelForAnonymousNotifiable(): void
    {
        $sender = new NotificationSender();
        $anonymous = new AnonymousNotifiable();

        $fired = [];
        foreach (['sending', 'sent', 'skipped', 'failed'] as $name) {
            $sender->getEventManager()->on('Model.Notification.' . $name, function () use (&$fired, $name): void {
                $fired[] = $name;
            });
        }

        $sender->sendNow($anonymous, new TestDatabaseNotification());

        $this->assertSame([], $fired);
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $saved = $notificationsTable->find()
            ->where(['type' => TestDatabaseNotification::class])
            ->first();
        $this->assertNull($saved);
    }

    /**
     * A sending listener setting a false result cancels the send.
     *
     * @return void
     */
    public function testSendNowCancelledBySendingListenerReturningFalse(): void
    {
        $sender = new NotificationSender();
        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->getEventManager()->on('Model.Notification.sending', function ($event): void {
            $event->setResult(false);
        });

        $sender->sendNow($entity, new TestDatabaseNotification());

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $saved = $notificationsTable->find()
            ->where(['type' => TestDatabaseNotification::class])
            ->first();
        $this->assertNull($saved);
    }

    /**
     * A rejected database save surfaces as failure, not as sent.
     *
     * @return void
     */
    public function testSendNowFailsWhenDatabaseSaveIsRejected(): void
    {
        $sender = new NotificationSender();
        $entity = new Entity([]);
        $entity->setSource('Users');

        $notification = new TestDatabaseNotification();

        $fired = [];
        foreach (['sent', 'failed'] as $name) {
            $sender->getEventManager()->on('Model.Notification.' . $name, function () use (&$fired, $name): void {
                $fired[] = $name;
            });
        }

        $thrown = null;
        try {
            $sender->sendNow($entity, $notification);
        } catch (Throwable $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(PersistenceFailedException::class, $thrown);
        $this->assertSame(['failed'], $fired);
    }

    /**
     * Sender dispatches typed event objects under the unchanged names.
     *
     * @return void
     */
    public function testSendNowDispatchesTypedSendingEventWithSenderSubject(): void
    {
        $sender = new NotificationSender();
        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $captured = null;
        $sender->getEventManager()->on('Model.Notification.sending', function ($event) use (&$captured): void {
            $captured = $event;
        });

        $sender->sendNow($entity, new TestDatabaseNotification());

        $this->assertInstanceOf(NotificationSendingEvent::class, $captured);
        $this->assertSame('Model.Notification.sending', $captured->getName());
        $this->assertSame($sender, $captured->getSubject());
        $this->assertSame($entity, $captured->getNotifiable());
    }

    /**
     * Routing helper passes the notification to required-parameter methods.
     *
     * @return void
     */
    public function testGetRoutingInfoPassesNotificationToRoutingMethod(): void
    {
        $sender = new NotificationSender();
        $entity = new class (['id' => 1]) extends Entity
        {
            public function routeNotificationForMail(Notification $notification): string
            {
                return 'required@example.com';
            }
        };
        $entity->setSource('Users');

        $route = $sender->getRoutingInfo($entity, 'mail', new TestDatabaseNotification());

        $this->assertSame('required@example.com', $route);
    }

    /**
     * Test that sendNow dispatches sent event
     *
     * @return void
     */
    public function testSendNowDispatchesSentEvent(): void
    {
        $sender = new NotificationSender();
        $notification = new TestDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $eventFired = false;
        $sender->getEventManager()->on('Model.Notification.sent', function () use (&$eventFired): void {
            $eventFired = true;
        });

        $sender->sendNow($entity, $notification);

        $this->assertTrue($eventFired);
    }

    /**
     * Test that formatNotifiables handles single entity
     *
     * @return void
     */
    public function testFormatNotifiablesHandlesSingleEntity(): void
    {
        $sender = new NotificationSender();
        $entity = new Entity();

        $reflection = new ReflectionClass($sender);
        $method = $reflection->getMethod('formatNotifiables');

        $result = $method->invoke($sender, $entity);

        $this->assertIsIterable($result);
        $resultArray = is_array($result) ? $result : iterator_to_array($result);
        $this->assertEquals([$entity], $resultArray);
    }

    /**
     * Test that formatNotifiables handles array of entities
     *
     * @return void
     */
    public function testFormatNotifiablesHandlesArrayOfEntities(): void
    {
        $sender = new NotificationSender();
        $entity1 = new Entity(['id' => 1]);
        $entity2 = new Entity(['id' => 2]);
        $entities = [$entity1, $entity2];

        $reflection = new ReflectionClass($sender);
        $method = $reflection->getMethod('formatNotifiables');

        $result = $method->invoke($sender, $entities);

        $this->assertIsIterable($result);
        $resultArray = is_array($result) ? $result : iterator_to_array($result);
        $this->assertCount(2, $resultArray);
        $this->assertSame($entity1, $resultArray[0]);
        $this->assertSame($entity2, $resultArray[1]);
    }

    /**
     * Test that sendNow handles multiple notifiables
     *
     * @return void
     */
    public function testSendNowHandlesMultipleNotifiables(): void
    {
        $sender = new NotificationSender();
        $notification = new TestDatabaseNotification();

        $entity1 = new Entity(['id' => 1]);
        $entity1->setSource('Users');

        $entity2 = new Entity(['id' => 2]);
        $entity2->setSource('Users');

        $sender->sendNow([$entity1, $entity2], $notification);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $saved = $notificationsTable->find()
            ->where(['type' => TestDatabaseNotification::class])
            ->toArray();

        $this->assertCount(2, $saved);
    }

    /**
     * Test that sendNow dispatches sending event
     *
     * @return void
     */
    public function testSendNowDispatchesSendingEvent(): void
    {
        $sender = new NotificationSender();
        $notification = new TestDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $eventFired = false;
        $sender->getEventManager()->on('Model.Notification.sending', function () use (&$eventFired): void {
            $eventFired = true;
        });

        $sender->sendNow($entity, $notification);

        $this->assertTrue($eventFired);
    }

    /**
     * Test that sendNow dispatches failed event on exception
     *
     * @return void
     */
    public function testSendNowDispatchesFailedEventOnException(): void
    {
        $sender = new NotificationSender();
        $notification = new TestDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        NotificationManager::drop('sms');
        NotificationManager::setConfig('sms', [
            'className' => TestThrowingChannel::class,
        ]);

        try {
            $eventFired = false;
            $exceptionCaught = null;
            $sender->getEventManager()->on('Model.Notification.failed', function ($event) use (&$eventFired, &$exceptionCaught): void {
                $eventFired = true;
                $exceptionCaught = $event->getData('exception');
            });

            $thrown = null;
            try {
                $sender->sendNow($entity, $notification, ['sms']);
            } catch (Throwable $e) {
                $thrown = $e;
            }

            $this->assertNotNull($thrown, 'sendNow should have rethrown the channel exception');
            $this->assertTrue($eventFired, 'Failed event should have been dispatched');
            $this->assertNotNull($exceptionCaught, 'Exception should have been caught in event');
        } finally {
            NotificationManager::drop('sms');
        }
    }

    /**
     * Test that the failed event is dispatched once per channel
     *
     * Ports test_notification_failed_is_dispatched_after_a_channel_dispatched_it_without_throwing:
     * the flag resets before each channel send, so a channel that reported
     * failure itself does not cause a double dispatch, and a later throwing
     * channel still reports.
     *
     * @return void
     */
    public function testFailedEventIsDispatchedOncePerChannel(): void
    {
        $sender = new NotificationSender();

        NotificationManager::setConfig('push', [
            'className' => TestSelfReportingChannel::class,
            'sender' => $sender,
            'channelName' => 'push',
        ]);
        NotificationManager::setConfig('sms', [
            'className' => TestThrowingChannel::class,
        ]);

        $failed = [];
        $sender->getEventManager()->on(
            'Model.Notification.failed',
            function ($event) use (&$failed): void {
                $failed[] = $event->getData('channel');
            },
        );

        $notifiable = new AnonymousNotifiable();
        $notification = new TestDatabaseNotification();

        try {
            $sender->sendNow($notifiable, $notification, ['push']);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException) {
            // Expected from the self-reporting channel.
        }

        try {
            $sender->sendNow($notifiable, $notification, ['sms']);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException) {
            $this->assertSame(['push', 'sms'], $failed);
        }
    }

    /**
     * Enum channel elements in via() resolve to their channel names.
     *
     * @return void
     */
    public function testViaWithEnumChannelIsResolved(): void
    {
        $sender = new NotificationSender();
        $notification = new class extends TestDatabaseNotification {
            /**
             * @return array<string|\UnitEnum>
             */
            public function via($notifiable): array
            {
                return [TestChannelNameEnum::Database];
            }
        };

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->sendNow($entity, $notification);

        $count = $this->getTableLocator()->get('Crustum/Notification.Notifications')
            ->find()
            ->where(['type' => $notification::class])
            ->count();
        $this->assertEquals(1, $count);
    }

    /**
     * Empty-string channel elements in via() are skipped.
     *
     * @return void
     */
    public function testViaWithEmptyStringChannelIsSkipped(): void
    {
        $sender = new NotificationSender();
        $notification = new class extends TestDatabaseNotification {
            public function via($notifiable): array
            {
                return ['database', ''];
            }
        };

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->sendNow($entity, $notification);

        $count = $this->getTableLocator()->get('Crustum/Notification.Notifications')
            ->find()
            ->where(['type' => $notification::class])
            ->count();
        $this->assertEquals(1, $count);
    }

    /**
     * A single channel returned as a string from via() is delivered.
     *
     * @return void
     */
    public function testViaWithStringReturnIsDelivered(): void
    {
        $sender = new NotificationSender();
        $notification = new class extends Notification {
            public function via($notifiable): string
            {
                return 'database';
            }

            /**
             * @return array<string, string>
             */
            public function toDatabase($notifiable): array
            {
                return ['message' => 'String via'];
            }
        };

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->sendNow($entity, $notification);

        $count = $this->getTableLocator()->get('Crustum/Notification.Notifications')
            ->find()
            ->where(['type' => $notification::class])
            ->count();
        $this->assertEquals(1, $count);
    }

    /**
     * Test that sendNow uses specified channels
     *
     * @return void
     */
    public function testSendNowUsesSpecifiedChannels(): void
    {
        $sender = new NotificationSender();
        $notification = new TestDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $channelsCalled = [];
        $sender->getEventManager()->on('Model.Notification.sent', function ($event) use (&$channelsCalled): void {
            $channelsCalled[] = $event->getData('channel');
        });

        $sender->sendNow($entity, $notification, ['database']);

        $this->assertContains('database', $channelsCalled);
    }

    /**
     * Test that sendNow skips empty channels
     *
     * @return void
     */
    public function testSendNowSkipsEmptyChannels(): void
    {
        $sender = new NotificationSender();
        $notification = new class extends TestDatabaseNotification {
            public function via($notifiable): array
            {
                return [];
            }
        };

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $eventFired = false;
        $sender->getEventManager()->on('Model.Notification.sent', function () use (&$eventFired): void {
            $eventFired = true;
        });

        $sender->sendNow($entity, $notification);

        $this->assertFalse($eventFired);
    }

    /**
     * Test getRoutingInfo with entity that has routing method
     *
     * @return void
     */
    public function testGetRoutingInfoWithEntityRoutingMethod(): void
    {
        $sender = new NotificationSender();
        $entity = new class extends Entity {
            public function routeNotificationForMail(): string
            {
                return 'test@example.com';
            }
        };

        $result = $sender->getRoutingInfo($entity, 'mail');

        $this->assertEquals('test@example.com', $result);
    }

    /**
     * Class-string, hyphenated and enum channel references all resolve
     * to the same routing method.
     *
     * @return void
     */
    public function testGetRoutingInfoResolvesChannelForms(): void
    {
        $sender = new NotificationSender();
        $entity = new class extends Entity {
            public function routeNotificationForMail(): string
            {
                return 'test@example.com';
            }

            public function routeNotificationForTestChannel(): string
            {
                return 'routed-target';
            }
        };

        $this->assertEquals('test@example.com', $sender->getRoutingInfo($entity, MailChannel::class));
        $this->assertEquals('test@example.com', $sender->getRoutingInfo($entity, TestChannelNameEnum::Mail));
        $this->assertEquals('routed-target', $sender->getRoutingInfo($entity, 'test-channel'));
        $this->assertEquals('routed-target', $sender->getRoutingInfo($entity, 'test_channel'));
    }

    /**
     * Test getRoutingInfo returns null when method doesn't exist
     *
     * @return void
     */
    public function testGetRoutingInfoReturnsNullWhenMethodDoesNotExist(): void
    {
        $sender = new NotificationSender();
        $entity = new Entity(['id' => 1]);

        $result = $sender->getRoutingInfo($entity, 'mail');

        $this->assertNull($result);
    }

    /**
     * Test that sendNow sets notification ID on clone
     *
     * @return void
     */
    public function testSendNowSetsNotificationId(): void
    {
        $sender = new NotificationSender();
        $notification = new TestDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $notificationId = null;
        $sender->getEventManager()->on('Model.Notification.sent', function ($event) use (&$notificationId): void {
            $notificationId = $event->getData('notification')->getId();
        });

        $sender->sendNow($entity, $notification);

        $this->assertNotNull($notificationId);
        $this->assertNotEmpty($notificationId);
    }

    /**
     * Test that sendNow preserves existing notification ID on clone
     *
     * @return void
     */
    public function testSendNowPreservesExistingNotificationId(): void
    {
        $sender = new NotificationSender();
        $notification = new TestDatabaseNotification();
        $notification->setId('123e4567-e89b-12d3-a456-426614174000');

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $notificationId = null;
        $sender->getEventManager()->on('Model.Notification.sent', function ($event) use (&$notificationId): void {
            $notificationId = $event->getData('notification')->getId();
        });

        $sender->sendNow($entity, $notification);

        $this->assertEquals('123e4567-e89b-12d3-a456-426614174000', $notificationId);
    }

    /**
     * Test sendNow preserves state mutated inside via()
     *
     * @return void
     */
    public function testSendNowPreservesNotificationStateMutatedInVia(): void
    {
        $sender = new NotificationSender();
        $notification = new TestNotificationWithViaMutation();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $channelData = null;
        $sender->getEventManager()->on('Model.Notification.sent', function ($event) use (&$channelData): void {
            $channelData = $event->getData('notification')->channelData;
        });

        $sender->sendNow($entity, $notification);

        $this->assertSame('mutated-in-via', $channelData);
    }

    /**
     * Test that sendNow dispatches skipped event when shouldSend returns false
     *
     * @return void
     */
    public function testSendNowDispatchesSkippedEventWhenShouldSendReturnsFalse(): void
    {
        $sender = new NotificationSender();
        $notification = new class extends TestDatabaseNotification {
            public function shouldSend($notifiable, string $channel): bool
            {
                return false;
            }
        };

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $skippedEventFired = false;
        $sentEventFired = false;
        $sender->getEventManager()->on('Model.Notification.skipped', function () use (&$skippedEventFired): void {
            $skippedEventFired = true;
        });
        $sender->getEventManager()->on('Model.Notification.sent', function () use (&$sentEventFired): void {
            $sentEventFired = true;
        });

        $sender->sendNow($entity, $notification);

        $this->assertTrue($skippedEventFired, 'Skipped event should have been dispatched');
        $this->assertFalse($sentEventFired, 'Sent event should not have been dispatched');
    }

    /**
     * shouldSend() is evaluated before the sending event is dispatched.
     *
     * @return void
     */
    public function testShouldSendIsEvaluatedBeforeSendingEvent(): void
    {
        $sender = new NotificationSender();
        $notification = new class extends TestDatabaseNotification {
            public static int $shouldSendCalls = 0;

            public function shouldSend($notifiable, string $channel): bool
            {
                static::$shouldSendCalls++;

                return false;
            }
        };
        $notificationClass = $notification::class;
        $notificationClass::$shouldSendCalls = 0;

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sendingCalls = 0;
        $sender->getEventManager()->on('Model.Notification.sending', function () use (&$sendingCalls): void {
            $sendingCalls++;
        });

        $sender->sendNow($entity, $notification);

        $this->assertSame(1, $notificationClass::$shouldSendCalls);
        $this->assertSame(0, $sendingCalls);
    }

    /**
     * Test that sendNow dispatches skipped event when sending event is stopped
     *
     * @return void
     */
    public function testSendNowDispatchesSkippedEventWhenSendingEventIsStopped(): void
    {
        $sender = new NotificationSender();
        $notification = new TestDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $skippedEventFired = false;
        $sender->getEventManager()->on('Model.Notification.sending', function ($event): void {
            $event->stopPropagation();
        });
        $sender->getEventManager()->on('Model.Notification.skipped', function () use (&$skippedEventFired): void {
            $skippedEventFired = true;
        });

        $sender->sendNow($entity, $notification);

        $this->assertTrue($skippedEventFired, 'Skipped event should have been dispatched');
    }

    /**
     * Test that afterSending is invoked after a successful channel send
     *
     * @return void
     */
    public function testSendNowCallsAfterSending(): void
    {
        $sender = new NotificationSender();
        $notification = new TestNotificationWithAfterSending();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->sendNow($entity, $notification);

        $this->assertSame($entity, TestNotificationWithAfterSending::$afterSendingNotifiable);
        $this->assertSame('database', TestNotificationWithAfterSending::$afterSendingChannel);
        $this->assertNotNull(TestNotificationWithAfterSending::$afterSendingResponse);
    }

    /**
     * Test viaConnections falls back to default connection for unmapped channels
     *
     * @return void
     */
    public function testQueueNotificationViaConnectionsFallback(): void
    {
        $sender = new NotificationSender();
        $notification = new TestQueuedNotificationWithViaConnections();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->send($entity, $notification);

        $this->assertJobCount(2);
        $this->assertCount(1, $this->getQueuedJobsByConfig('sync'));
        $this->assertCount(1, $this->getQueuedJobsByConfig('redis'));
    }

    /**
     * Test viaQueues falls back to default queue for unmapped channels
     *
     * @return void
     */
    public function testQueueNotificationViaQueuesFallback(): void
    {
        $sender = new NotificationSender();
        $notification = new TestQueuedNotificationWithViaQueues();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->send($entity, $notification);

        $this->assertJobCount(2);
        $this->assertJobQueuedToQueue('admin_notifications', SendQueuedNotificationJob::class);
        $this->assertJobQueuedToQueue('dummy', SendQueuedNotificationJob::class);
    }

    /**
     * Test send formats a single notifiable before queueing
     *
     * @return void
     */
    public function testSendFormatsSingleNotifiableForQueue(): void
    {
        $sender = new NotificationSender();
        $notification = new TestQueuedDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->send($entity, $notification);

        $this->assertJobQueued(SendQueuedNotificationJob::class);
        $this->assertJobCount(1);
    }

    /**
     * The notification locale wins over the sender locale when queueing,
     * matching sendNow precedence.
     *
     * @return void
     */
    public function testQueuedNotificationLocaleWinsOverSenderLocale(): void
    {
        $sender = new NotificationSender('de');
        $notification = (new TestQueuedDatabaseNotification())->locale('fr');

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->send($entity, $notification);

        $jobs = $this->getQueuedJobsByClass(SendQueuedNotificationJob::class);
        $this->assertCount(1, $jobs);
        $this->assertSame('fr', $jobs[0]['data']['notification']['locale']);
    }

    /**
     * The sender locale is stamped onto queued notifications that carry
     * no locale of their own.
     *
     * @return void
     */
    public function testQueuedNotificationInheritsSenderLocaleWhenUnset(): void
    {
        $sender = new NotificationSender('de');
        $notification = new TestQueuedDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->send($entity, $notification);

        $jobs = $this->getQueuedJobsByClass(SendQueuedNotificationJob::class);
        $this->assertCount(1, $jobs);
        $this->assertSame('de', $jobs[0]['data']['notification']['locale']);
    }

    /**
     * After-commit queued notifications push only on transaction commit.
     *
     * @return void
     */
    public function testQueuedAfterCommitNotificationWaitsForCommit(): void
    {
        $sender = new NotificationSender();
        $notification = (new TestQueuedDatabaseNotification())->afterCommit();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $connection = ConnectionManager::get('default');
        $this->assertInstanceOf(Connection::class, $connection);
        $connection->transactional(
            function () use ($sender, $entity, $notification): void {
                $sender->send($entity, $notification);
                $this->assertJobCount(0);
            },
        );

        $this->assertJobCount(1);
    }

    /**
     * After-commit queued notifications are discarded on rollback.
     *
     * @return void
     */
    public function testQueuedAfterCommitNotificationDiscardedOnRollback(): void
    {
        $sender = new NotificationSender();
        $notification = (new TestQueuedDatabaseNotification())->afterCommit();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $connection = ConnectionManager::get('default');
        $this->assertInstanceOf(Connection::class, $connection);

        $exception = null;
        try {
            $connection->transactional(
                function () use ($sender, $entity, $notification): never {
                    $sender->send($entity, $notification);
                    throw new RuntimeException('rollback please');
                },
            );
        } catch (RuntimeException $caught) {
            $exception = $caught;
        }

        $this->assertSame('rollback please', $exception->getMessage());

        $this->assertJobCount(0);
    }

    /**
     * After-commit queued notifications dispatch immediately outside
     * a transaction.
     *
     * @return void
     */
    public function testQueuedAfterCommitNotificationDispatchesImmediatelyWithoutTransaction(): void
    {
        $sender = new NotificationSender();
        $notification = (new TestQueuedDatabaseNotification())->afterCommit();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->send($entity, $notification);

        $this->assertJobCount(1);
    }

    /**
     * Queued notifications wait for the transaction commit by default.
     *
     * @return void
     */
    public function testQueuedNotificationWaitsForCommitByDefault(): void
    {
        $sender = new NotificationSender();
        $notification = new TestQueuedDatabaseNotification();

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $connection = ConnectionManager::get('default');
        $this->assertInstanceOf(Connection::class, $connection);
        $connection->transactional(
            function () use ($sender, $entity, $notification): void {
                $sender->send($entity, $notification);
                $this->assertJobCount(0);
            },
        );

        $this->assertJobCount(1);
    }

    /**
     * Opting out with afterCommit(false) restores immediate dispatch
     * inside a transaction.
     *
     * @return void
     */
    public function testQueuedAfterCommitOptOutDispatchesInsideTransaction(): void
    {
        $sender = new NotificationSender();
        $notification = (new TestQueuedDatabaseNotification())->afterCommit(false);

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $connection = ConnectionManager::get('default');
        $this->assertInstanceOf(Connection::class, $connection);
        $connection->transactional(
            function () use ($sender, $entity, $notification): void {
                $sender->send($entity, $notification);
                $this->assertJobCount(1);
            },
        );

        $this->assertJobCount(1);
    }

    /**
     * Every channel of one send receives the same notification id, even
     * when the database channel returns a row with a different id.
     *
     * @return void
     */
    public function testAllChannelsShareSameNotificationId(): void
    {
        $seenIds = [];

        $databaseStub = new class ($seenIds) implements ChannelInterface
        {
            /**
             * @param array<int, string|null> $seenIds Seen notification ids
             */
            public function __construct(
                protected array &$seenIds,
            ) {
            }

            public function send(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): mixed
            {
                $this->seenIds[] = $notification->getId();

                return new NotificationEntity(['id' => 'foreign-row-id']);
            }
        };
        $captureStub = new class ($seenIds) implements ChannelInterface
        {
            /**
             * @param array<int, string|null> $seenIds Seen notification ids
             */
            public function __construct(
                protected array &$seenIds,
            ) {
            }

            public function send(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): mixed
            {
                $this->seenIds[] = $notification->getId();

                return null;
            }
        };

        $notification = new class extends TestDatabaseNotification {
            public function via($notifiable): array
            {
                return ['database', 'capture'];
            }
        };

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $registry = NotificationManager::getRegistry();
        $registry->set('database', $databaseStub);
        $registry->set('capture', $captureStub);

        try {
            (new NotificationSender())->sendNow($entity, $notification);
        } finally {
            $registry->unload('database');
            $registry->unload('capture');
        }

        $this->assertCount(2, $seenIds);
        $this->assertNotNull($seenIds[0]);
        $this->assertSame($seenIds[0], $seenIds[1]);
    }

    /**
     * Queued payloads carry the DTO envelope with full entity identity.
     *
     * @return void
     */
    public function testQueuedPayloadCarriesDtoEnvelopeForEntity(): void
    {
        $sender = new NotificationSender();
        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $sender->send($entity, new TestQueuedDatabaseNotification());

        $jobs = $this->getQueuedJobsByClass(SendQueuedNotificationJob::class);
        $this->assertCount(1, $jobs);
        $data = $jobs[0]['data'];
        $this->assertSame('entity', $data['notifiable']['kind']);
        $this->assertSame('Users', $data['notifiable']['model']);
        $this->assertSame([1], $data['notifiable']['foreignKey']);
        $this->assertSame(TestQueuedDatabaseNotification::class, $data['notification']['class']);
        $this->assertSame(['database'], $data['channels']);
    }

    /**
     * Anonymous queued notifications are queued with their routes.
     *
     * @return void
     */
    public function testQueuedAnonymousNotificationIsQueuedWithRoutes(): void
    {
        $sender = new NotificationSender();
        $anonymous = (new AnonymousNotifiable())->route('mail', 'ops@example.com');

        $sender->send($anonymous, new TestQueuedDatabaseNotification());

        $jobs = $this->getQueuedJobsByClass(SendQueuedNotificationJob::class);
        $this->assertCount(1, $jobs);
        $data = $jobs[0]['data'];
        $this->assertSame('anonymous', $data['notifiable']['kind']);
        $this->assertSame(['mail' => 'ops@example.com'], $data['notifiable']['anonymousRoutes']);
    }

    /**
     * Queued notifications without the DTO marker are rejected loudly.
     *
     * @return void
     */
    public function testQueuedNotificationWithoutDtoMarkerIsRejected(): void
    {
        $sender = new NotificationSender();
        $notification = new class extends TestDatabaseNotification implements ShouldQueueInterface {
        };

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $thrown = null;
        try {
            $sender->send($entity, $notification);
        } catch (InvalidArgumentException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown);
        $this->assertJobCount(0);
    }

    /**
     * Composite primary keys travel in full in the queued payload.
     *
     * @return void
     */
    public function testQueuedPayloadCarriesCompositeForeignKey(): void
    {
        $locator = $this->getTableLocator();
        $locator->remove('CompositeOwners');
        $locator->setConfig('CompositeOwners', [
            'className' => CompositeOwnerTable::class,
        ]);

        try {
            $entity = new Entity(['tenant_id' => 7, 'id' => 9]);
            $entity->setSource('CompositeOwners');

            (new NotificationSender())->send($entity, new TestQueuedDatabaseNotification());

            $jobs = $this->getQueuedJobsByClass(SendQueuedNotificationJob::class);
            $this->assertCount(1, $jobs);
            $this->assertSame([7, 9], $jobs[0]['data']['notifiable']['foreignKey']);
        } finally {
            $locator->remove('CompositeOwners');
        }
    }

    /**
     * Associations loaded on the notifiable travel as relation names.
     *
     * @return void
     */
    public function testQueuedPayloadCarriesLoadedRelations(): void
    {
        $user = $this->getTableLocator()->get('Users')->get(1, contain: ['Posts']);

        (new NotificationSender())->send($user, new TestQueuedDatabaseNotification());

        $jobs = $this->getQueuedJobsByClass(SendQueuedNotificationJob::class);
        $this->assertCount(1, $jobs);
        $this->assertSame(['Posts'], $jobs[0]['data']['notifiable']['relations']);
    }

    /**
     * A failure while building a later recipient aborts the whole
     * fan-out before any job is pushed.
     *
     * @return void
     */
    public function testQueueFanOutIsAtomicWhenSecondRecipientIsInvalid(): void
    {
        $valid = new Entity(['id' => 1]);
        $valid->setSource('Users');
        $sourceless = new Entity(['id' => 2]);

        $thrown = null;
        try {
            (new NotificationSender())->send([$valid, $sourceless], new TestQueuedDatabaseNotification());
        } catch (InvalidArgumentException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown);
        $this->assertJobCount(0);
    }

    /**
     * Entity values inside DTO data are rejected before any push.
     *
     * @return void
     */
    public function testQueueRejectsEntityValuesInDtoDataBeforePushing(): void
    {
        $notification = new class (new Entity(['id' => 5])) extends TestDatabaseNotification implements ShouldQueueInterface, DtoNotificationInterface
        {
            /**
             * @param \Cake\Datasource\EntityInterface $contained Contained entity
             */
            public function __construct(
                public EntityInterface $contained,
            ) {
            }
        };

        $entity = new Entity(['id' => 1]);
        $entity->setSource('Users');

        $thrown = null;
        try {
            (new NotificationSender())->send($entity, $notification);
        } catch (InvalidArgumentException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown);
        $this->assertStringContainsString('represented by their ids', $thrown->getMessage());
        $this->assertJobCount(0);
    }
}
