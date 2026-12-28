<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Model\Table;

use Cake\TestSuite\TestCase;
use Crustum\Notification\Model\Table\NotificationsTable;
use Override;

/**
 * NotificationsTable Test Case
 *
 * Tests custom finders and table functionality
 */
class NotificationsTableTest extends TestCase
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
     * Test subject
     *
     * @var \Crustum\Notification\Model\Table\NotificationsTable
     */
    protected NotificationsTable $Notifications;

    /**
     * Set up test case
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        /** @var \Crustum\Notification\Model\Table\NotificationsTable $notificationsTable */
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $this->Notifications = $notificationsTable;
    }

    /**
     * Tear down test case
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->getTableLocator()->clear();

        parent::tearDown();
    }

    /**
     * Test findRead custom finder returns only read notifications
     *
     * @return void
     */
    public function testFindRead(): void
    {
        $query = $this->Notifications->find('read');
        $results = $query->all()->extract('id')->toArray();

        $this->assertCount(1, $results);
        $this->assertContains('a1111111-1111-4111-8111-111111111111', $results);
    }

    /**
     * Test findUnread custom finder returns only unread notifications
     *
     * @return void
     */
    public function testFindUnread(): void
    {
        $query = $this->Notifications->find('unread');
        $results = $query->all()->extract('id')->toArray();

        $this->assertCount(2, $results);
        $this->assertContains('b2222222-2222-4222-8222-222222222222', $results);
        $this->assertContains('c3333333-3333-4333-8333-333333333333', $results);
    }

    /**
     * Test findForModel finder with model parameter only
     *
     * @return void
     */
    public function testFindForModelWithModelOnly(): void
    {
        $query = $this->Notifications->find('forModel', model: 'Users');
        $results = $query->all();

        $this->assertCount(2, $results);
        foreach ($results as $notification) {
            /** @var \Crustum\Notification\Model\Entity\Notification $notification */
            $this->assertEquals('Users', $notification->model);
        }
    }

    /**
     * Test findForModel finder with both model and foreign_key parameters
     *
     * @return void
     */
    public function testFindForModelWithModelAndForeignKey(): void
    {
        $query = $this->Notifications->find(
            'forModel',
            model: 'Users',
            foreign_key: 'user-uuid-1',
        );
        $results = $query->all();

        $this->assertCount(2, $results);
        foreach ($results as $notification) {
            /** @var \Crustum\Notification\Model\Entity\Notification $notification */
            $this->assertEquals('Users', $notification->model);
            $this->assertEquals('user-uuid-1', $notification->foreign_key);
        }
    }

    /**
     * Test markAsRead marks notification as read
     *
     * @return void
     */
    public function testMarkAsRead(): void
    {
        /** @var \Crustum\Notification\Model\Entity\Notification $notification */
        $notification = $this->Notifications->find('unread')->first();
        $this->assertNull($notification->read_at);

        $success = $this->Notifications->markAsRead($notification->id);

        $this->assertTrue($success);

        $notification = $this->Notifications->get($notification->id);
        $this->assertNotNull($notification->read_at);
    }

    /**
     * Test markAsRead returns false if already read
     *
     * @return void
     */
    public function testMarkAsReadReturnsFalseIfAlreadyRead(): void
    {
        /** @var \Crustum\Notification\Model\Entity\Notification $notification */
        $notification = $this->Notifications->find('read')->first();

        $success = $this->Notifications->markAsRead($notification->id);

        $this->assertFalse($success);
    }

    /**
     * Test markManyAsRead marks multiple notifications
     *
     * @return void
     */
    public function testMarkManyAsRead(): void
    {
        $notifications = $this->Notifications->find('unread')->all();
        $ids = $notifications->extract('id')->toArray();

        $count = $this->Notifications->markManyAsRead($ids);

        $this->assertGreaterThan(0, $count);

        foreach ($ids as $id) {
            /** @var \Crustum\Notification\Model\Entity\Notification $notification */
            $notification = $this->Notifications->get($id);
            $this->assertNotNull($notification->read_at);
        }
    }

    /**
     * Test markAllAsRead marks all for specific entity
     *
     * @return void
     */
    public function testMarkAllAsRead(): void
    {
        $unreadBefore = $this->Notifications
            ->find('forModel', model: 'Users', foreign_key: 'user-uuid-1')
            ->find('unread')
            ->count();

        if ($unreadBefore === 0) {
            $this->markTestSkipped('No unread notifications in fixture for user-uuid-1');
        }

        $count = $this->Notifications->markAllAsRead('Users', 'user-uuid-1');

        $this->assertEquals($unreadBefore, $count);

        $unreadAfter = $this->Notifications
            ->find('forModel', model: 'Users', foreign_key: 'user-uuid-1')
            ->find('unread')
            ->count();

        $this->assertEquals(0, $unreadAfter);
    }

    /**
     * Test markManyAsUnread marks multiple notifications as unread
     *
     * @return void
     */
    public function testMarkManyAsUnread(): void
    {
        $notifications = $this->Notifications->find('read')->all();
        $ids = $notifications->extract('id')->toArray();
        $this->assertNotEmpty($ids);

        $count = $this->Notifications->markManyAsUnread($ids);

        $this->assertEquals(count($ids), $count);

        foreach ($ids as $id) {
            /** @var \Crustum\Notification\Model\Entity\Notification $notification */
            $notification = $this->Notifications->get($id);
            $this->assertNull($notification->read_at);
        }
    }

    /**
     * Test markAllAsUnread marks all for specific entity as unread
     *
     * @return void
     */
    public function testMarkAllAsUnread(): void
    {
        $readBefore = $this->Notifications
            ->find('forModel', model: 'Users', foreign_key: 'user-uuid-1')
            ->find('read')
            ->count();
        $this->assertGreaterThan(0, $readBefore);

        $count = $this->Notifications->markAllAsUnread('Users', 'user-uuid-1');

        $this->assertEquals($readBefore, $count);
        $readAfter = $this->Notifications
            ->find('forModel', model: 'Users', foreign_key: 'user-uuid-1')
            ->find('read')
            ->count();
        $this->assertEquals(0, $readAfter);
    }

    /**
     * Test markAsUnread marks notification as unread
     *
     * @return void
     */
    public function testMarkAsUnread(): void
    {
        /** @var \Crustum\Notification\Model\Entity\Notification $notification */
        $notification = $this->Notifications->find('read')->first();
        $this->assertNotNull($notification->read_at);

        $success = $this->Notifications->markAsUnread($notification->id);

        $this->assertTrue($success);

        $notification = $this->Notifications->get($notification->id);
        $this->assertNull($notification->read_at);
    }

    /**
     * An explicit id in the entity data survives marshalling on save.
     *
     * @return void
     */
    public function testNewEntityPreservesExplicitId(): void
    {
        $id = 'd4444444-4444-4444-8444-444444444444';
        $entity = $this->Notifications->newEntity([
            'id' => $id,
            'model' => 'Users',
            'foreign_key' => '1',
            'type' => 'App\\Notification\\WelcomeNotification',
            'data' => ['message' => 'Preserved id'],
        ]);

        $saved = $this->Notifications->save($entity);

        $this->assertNotFalse($saved);
        $this->assertSame($id, $saved->get('id'));
    }

    /**
     * Missing ids return false instead of throwing, per the documented
     * boolean contract of the mark methods.
     *
     * @return void
     */
    public function testMarkMethodsReturnFalseForMissingId(): void
    {
        $missingId = 'f6666666-6666-4666-8666-666666666666';

        $this->assertFalse($this->Notifications->markAsRead($missingId));
        $this->assertFalse($this->Notifications->markAsUnread($missingId));
        $this->assertFalse($this->Notifications->markAsRead($missingId, 'Users', '1'));
        $this->assertFalse($this->Notifications->markAsUnread($missingId, 'Users', '1'));
    }

    /**
     * Bulk marking bumps the modified timestamp like the single save path.
     *
     * @return void
     */
    public function testBulkMarkingBumpsModified(): void
    {
        $unreadId = 'b2222222-2222-4222-8222-222222222222';
        $originalModified = $this->Notifications->get($unreadId)->get('modified');

        $this->Notifications->markManyAsRead([$unreadId]);

        $afterMany = $this->Notifications->get($unreadId);
        $this->assertNotEquals($originalModified, $afterMany->get('modified'));

        $readId = 'a1111111-1111-4111-8111-111111111111';
        $originalModified = $this->Notifications->get($readId)->get('modified');

        $this->Notifications->markAllAsUnread('Users', 'user-uuid-1');

        $afterAll = $this->Notifications->get($readId);
        $this->assertNotEquals($originalModified, $afterAll->get('modified'));
    }

    /**
     * The notifications schema carries the owner lookup indexes, matching
     * the shipped migration.
     *
     * @return void
     */
    public function testNotificationsSchemaHasOwnerIndexes(): void
    {
        $schema = $this->Notifications->getSchema();

        $this->assertContains('idx_notifiable', $schema->indexes());
        $index = $schema->getIndex('idx_notifiable');
        $this->assertNotNull($index);
        $this->assertEquals(['model', 'foreign_key', 'created'], $index['columns']);
    }
}
