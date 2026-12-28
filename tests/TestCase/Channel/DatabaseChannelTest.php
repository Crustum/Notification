<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Channel;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Channel\DatabaseChannel;
use Crustum\Notification\Message\DatabaseMessage;
use Crustum\Notification\Model\Table\NotificationsTable;
use Crustum\Notification\Notification;
use Override;
use RuntimeException;

/**
 * DatabaseChannel Test Case
 *
 * Tests the database channel functionality for storing notifications
 */
class DatabaseChannelTest extends TestCase
{
    /**
     * Fixtures to load
     *
     * @var array<string>
     */
    #[Override]
    protected array $fixtures = [
        'plugin.Crustum/Notification.Notifications',
    ];

    /**
     * Test that send stores notification in database
     *
     * @return void
     */
    public function testSendStoresNotification(): void
    {
        $channel = new DatabaseChannel();
        $notification = new SimpleTestNotification();
        $notification->setId('123e4567-e89b-12d3-a456-426614174000');

        $entity = new Entity(['id' => 99]);
        $entity->setSource('Users');

        /** @var \Crustum\Notification\Model\Entity\Notification $result */
        $result = $channel->send($entity, $notification);

        $this->assertNotFalse($result);
        $this->assertEquals('Users', $result->model);
        $this->assertEquals('99', $result->foreign_key);
        $this->assertEquals(SimpleTestNotification::class, $result->type);
        $this->assertEquals(['test' => 'data'], $result->data);
    }

    /**
     * A custom database route on the entity controls storage.
     *
     * @return void
     */
    public function testSendUsesEntityDatabaseRoute(): void
    {
        $locator = $this->getTableLocator();
        $locator->remove('CustomNotifications');
        $locator->setConfig('CustomNotifications', [
            'className' => NotificationsTable::class,
            'table' => 'notifications',
        ]);

        try {
            $entity = new class (['id' => 7]) extends Entity
            {
                public bool $databaseRouteCalled = false;

                public function routeNotificationForDatabase(?Notification $notification = null): mixed
                {
                    $this->databaseRouteCalled = true;
                    $locator = FactoryLocator::get('Table');

                    return $locator->get('CustomNotifications');
                }
            };
            $entity->setSource('Users');

            $channel = new DatabaseChannel();
            $result = $channel->send($entity, new SimpleTestNotification());

            $this->assertTrue($entity->databaseRouteCalled);
            $this->assertNotFalse($result);
            $custom = $locator->get('CustomNotifications');
            $this->assertSame(1, $custom->find()->where(['foreign_key' => '7'])->count());
        } finally {
            $locator->remove('CustomNotifications');
        }
    }

    /**
     * Composite primary keys are encoded in full, not truncated.
     *
     * @return void
     */
    public function testSendEncodesCompositePrimaryKeyInFull(): void
    {
        $locator = $this->getTableLocator();
        $locator->remove('CompositeOwners');
        $locator->setConfig('CompositeOwners', [
            'className' => CompositeOwnerTable::class,
        ]);

        try {
            $entity = new Entity(['tenant_id' => 7, 'id' => 9]);
            $entity->setSource('CompositeOwners');

            $channel = new DatabaseChannel();
            $result = $channel->send($entity, new SimpleTestNotification());

            $this->assertInstanceOf(EntityInterface::class, $result);
            $this->assertSame('["7","9"]', $result->get('foreign_key'));
        } finally {
            $locator->remove('CompositeOwners');
        }
    }

    /**
     * A notification defining neither toDatabase() nor toArray() fails
     * loudly instead of storing an empty payload.
     *
     * @return void
     */
    public function testSendThrowsWhenNotificationHasNoDatabaseDataMethods(): void
    {
        $notification = new class extends Notification
        {
            /**
             * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
             * @return array<string>
             */
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['database'];
            }
        };

        $entity = new Entity(['id' => 99]);
        $entity->setSource('Users');

        $channel = new DatabaseChannel();

        $thrown = null;
        try {
            $channel->send($entity, $notification);
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'Missing data methods must fail loudly');
        $this->assertStringContainsString('missing toDatabase / toArray method', $thrown->getMessage());
    }

    /**
     * A result object exposing only a public data property is stored.
     *
     * @return void
     */
    public function testSendReadsPublicDataPropertyFromResultObject(): void
    {
        $notification = new class extends Notification
        {
            /**
             * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
             * @return array<string>
             */
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['database'];
            }

            /**
             * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
             * @return object
             */
            public function toDatabase(EntityInterface|AnonymousNotifiable $notifiable): object
            {
                return new class {
                    /**
                     * @var array<string, string>
                     */
                    public array $data = ['source' => 'property'];
                };
            }
        };

        $entity = new Entity(['id' => 99]);
        $entity->setSource('Users');

        $channel = new DatabaseChannel();
        /** @var \Crustum\Notification\Model\Entity\Notification $result */
        $result = $channel->send($entity, $notification);

        $this->assertNotFalse($result);
        $this->assertEquals(['source' => 'property'], $result->data);
    }

    /**
     * A notification defining only toArray() stores that data.
     *
     * @return void
     */
    public function testSendUsesToArrayOnlyNotification(): void
    {
        $notification = new class extends Notification
        {
            /**
             * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
             * @return array<string>
             */
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['database'];
            }

            /**
             * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
             * @return array<string, string>
             */
            public function toArray(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['source' => 'toArray'];
            }
        };

        $entity = new Entity(['id' => 99]);
        $entity->setSource('Users');

        $channel = new DatabaseChannel();
        /** @var \Crustum\Notification\Model\Entity\Notification $result */
        $result = $channel->send($entity, $notification);

        $this->assertNotFalse($result);
        $this->assertEquals(['source' => 'toArray'], $result->data);
    }

    /**
     * Stored payload carries the preset id and starts unread.
     *
     * @return void
     */
    public function testSendStoresPresetIdAndUnreadState(): void
    {
        $channel = new DatabaseChannel();
        $notification = new SimpleTestNotification();
        $notification->setId('123e4567-e89b-12d3-a456-426614174001');

        $entity = new Entity(['id' => 99]);
        $entity->setSource('Users');

        /** @var \Crustum\Notification\Model\Entity\Notification $result */
        $result = $channel->send($entity, $notification);

        $this->assertNotFalse($result);
        $this->assertSame('123e4567-e89b-12d3-a456-426614174001', $result->get('id'));
        $this->assertNull($result->get('read_at'));
        $this->assertEquals(['test' => 'data'], $result->data);
    }

    /**
     * A DatabaseMessage result stores its data payload, nested values included.
     *
     * @return void
     */
    public function testSendStoresDatabaseMessageData(): void
    {
        $notification = new class extends Notification
        {
            /**
             * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
             * @return array<string>
             */
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['database'];
            }

            /**
             * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
             * @return \Crustum\Notification\Message\DatabaseMessage
             */
            public function toDatabase(EntityInterface|AnonymousNotifiable $notifiable): DatabaseMessage
            {
                return (new DatabaseMessage())->data([
                    'message' => 'Hi',
                    'meta' => ['priority' => 1],
                ]);
            }
        };

        $entity = new Entity(['id' => 99]);
        $entity->setSource('Users');

        $channel = new DatabaseChannel();
        /** @var \Crustum\Notification\Model\Entity\Notification $result */
        $result = $channel->send($entity, $notification);

        $this->assertNotFalse($result);
        $this->assertEquals(['message' => 'Hi', 'meta' => ['priority' => 1]], $result->data);
    }

    /**
     * Anonymous notifiables store nothing and return null.
     *
     * @return void
     */
    public function testAnonymousSendStoresNothing(): void
    {
        $table = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $before = $table->find()->count();

        $channel = new DatabaseChannel();
        $anonymous = (new AnonymousNotifiable())->route('mail', 'admin@example.com');
        $result = $channel->send($anonymous, new SimpleTestNotification());

        $this->assertNull($result);
        $this->assertSame($before, $table->find()->count());
    }
}
