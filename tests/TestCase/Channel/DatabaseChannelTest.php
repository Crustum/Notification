<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Channel;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use Crustum\Notification\Channel\DatabaseChannel;
use Crustum\Notification\Model\Table\NotificationsTable;
use Crustum\Notification\Notification;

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
}
