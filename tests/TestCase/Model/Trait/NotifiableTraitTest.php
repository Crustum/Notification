<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Model\Trait;

use Cake\I18n\DateTime;
use Cake\ORM\Association\HasMany;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use Crustum\Notification\Model\Entity\Notification as NotificationEntity;
use Crustum\Notification\Notification;
use Crustum\Notification\NotificationManager;
use Crustum\Notification\Test\TestCase\TestDatabaseNotification;
use Override;
use TestApp\Model\Table\UsersTable;

/**
 * NotifiableTrait Test Case
 *
 * Tests the NotifiableTrait methods via UsersTable
 */
class NotifiableTraitTest extends TestCase
{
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
     * Test subject
     *
     * @var \TestApp\Model\Table\UsersTable
     */
    protected UsersTable $Users;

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

        /** @var \TestApp\Model\Table\UsersTable $usersTable */
        $usersTable = $this->getTableLocator()->get('Users');
        $this->Users = $usersTable;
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
        $this->getTableLocator()->clear();

        parent::tearDown();
    }

    /**
     * Test notify method sends notification
     *
     * @return void
     */
    public function testNotifySendsNotification(): void
    {
        $notification = new TestDatabaseNotification();

        $user = new Entity(['id' => 1]);
        $user->setSource('Users');

        $this->Users->notify($user, $notification);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $saved = $notificationsTable->find()
            ->where(['type' => TestDatabaseNotification::class, 'foreign_key' => '1'])
            ->first();

        $this->assertNotNull($saved);
        /** @var \Crustum\Notification\Model\Entity\Notification $saved */

        $this->assertEquals('Users', $saved->model);
        $this->assertEquals('1', $saved->foreign_key);
    }

    /**
     * Test notifyNow method sends notification immediately
     *
     * @return void
     */
    public function testNotifyNowSendsNotificationImmediately(): void
    {
        $notification = new TestDatabaseNotification();

        $user = new Entity(['id' => 1]);
        $user->setSource('Users');

        $this->Users->notifyNow($user, $notification);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $saved = $notificationsTable->find()
            ->where(['type' => TestDatabaseNotification::class, 'foreign_key' => '1'])
            ->first();

        $this->assertInstanceOf(NotificationEntity::class, $saved);
        $this->assertEquals('Users', $saved->model);
    }

    /**
     * Test notifyNow method with specific channels
     *
     * @return void
     */
    public function testNotifyNowWithSpecificChannels(): void
    {
        $notification = new TestDatabaseNotification();

        $user = new Entity(['id' => 1]);
        $user->setSource('Users');

        $this->Users->notifyNow($user, $notification, ['database']);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $saved = $notificationsTable->find()
            ->where(['type' => TestDatabaseNotification::class, 'foreign_key' => '1'])
            ->first();

        $this->assertNotNull($saved);
    }

    /**
     * Test routeNotificationFor returns association for database channel
     *
     * @return void
     */
    public function testRouteNotificationForDatabase(): void
    {
        $user = $this->Users->newEntity(['id' => 1, 'username' => 'testuser', 'email' => 'test@example.com']);

        $route = $this->Users->routeNotificationFor($user, 'database');

        $this->assertNotNull($route);
        $this->assertTrue($this->Users->hasAssociation('Notifications'));
    }

    /**
     * Test routeNotificationFor returns null for unknown channel
     *
     * @return void
     */
    public function testRouteNotificationForUnknownChannel(): void
    {
        $user = $this->Users->newEntity(['id' => 1, 'username' => 'testuser', 'email' => 'test@example.com']);

        $route = $this->Users->routeNotificationFor($user, 'unknown');

        $this->assertNull($route);
    }

    /**
     * Test routeNotificationFor uses entity method if exists
     *
     * @return void
     */
    public function testRouteNotificationForUsesEntityMethod(): void
    {
        $notification = new TestDatabaseNotification();
        $user = $this->Users->newEntity(['id' => 1, 'username' => 'testuser', 'email' => 'test@example.com']);

        $route = $this->Users->routeNotificationFor($user, 'mail', $notification);

        $this->assertEquals('test@example.com', $route);
    }

    /**
     * Multi-word channel names derive camelized routing method names.
     *
     * @return void
     */
    public function testRouteNotificationForMultiWordChannel(): void
    {
        $entity = new class (['id' => 1]) extends Entity
        {
            public function routeNotificationForTestChannel(?Notification $notification = null): string
            {
                return 'routed-target';
            }
        };
        $entity->setSource('Users');

        $this->assertEquals('routed-target', $this->Users->routeNotificationFor($entity, 'test_channel'));
        $this->assertEquals('routed-target', $this->Users->routeNotificationFor($entity, 'test-channel'));
    }

    /**
     * Without a routing method, the mail route falls back to the
     * entity email value.
     *
     * @return void
     */
    public function testRouteNotificationForMailFallsBackToEmailProperty(): void
    {
        $entity = new Entity(['id' => 1, 'email' => 'trait@example.com']);
        $entity->setSource('Users');

        $route = $this->Users->routeNotificationFor($entity, 'mail');

        $this->assertEquals('trait@example.com', $route);
    }

    /**
     * An existing routing method stays authoritative for mail, even
     * when it returns null.
     *
     * @return void
     */
    public function testRouteNotificationForMailMethodResultIsAuthoritative(): void
    {
        $entity = new class (['id' => 1, 'email' => 'trait@example.com']) extends Entity
        {
            public function routeNotificationForMail(?Notification $notification = null): null
            {
                return null;
            }
        };
        $entity->setSource('Users');

        $route = $this->Users->routeNotificationFor($entity, 'mail');

        $this->assertNull($route);
    }

    /**
     * Protected routing methods are not invoked from the trait scope.
     *
     * @return void
     */
    public function testRouteNotificationForSkipsProtectedMethod(): void
    {
        $entity = new class (['id' => 1]) extends Entity
        {
            protected function routeNotificationForMail(?Notification $notification = null): string
            {
                return 'protected@example.com';
            }
        };
        $entity->setSource('Users');

        $route = $this->Users->routeNotificationFor($entity, 'mail', new TestDatabaseNotification());

        $this->assertNull($route);
    }

    /**
     * Test markNotificationAsRead marks notification as read
     *
     * @return void
     */
    public function testMarkNotificationAsRead(): void
    {
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $notification = $notificationsTable->newEntity([
            'type' => TestDatabaseNotification::class,
            'model' => 'Users',
            'foreign_key' => '1',
            'data' => ['message' => 'Test'],
        ]);
        $savedNotification = $notificationsTable->save($notification);
        $this->assertNotFalse($savedNotification, 'Notification should be saved');
        $notificationId = $savedNotification->get('id');

        $user = new Entity(['id' => 1]);
        $result = $this->Users->markNotificationAsRead($user, $notificationId);

        $this->assertTrue($result);

        $saved = $notificationsTable->get($notificationId);
        $this->assertNotNull($saved->get('read_at'));
    }

    /**
     * Another entity cannot mark someone else's notification as read.
     *
     * @return void
     */
    public function testMarkNotificationAsReadRejectsWrongOwner(): void
    {
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $notification = $notificationsTable->newEntity([
            'type' => TestDatabaseNotification::class,
            'model' => 'Users',
            'foreign_key' => '1',
            'data' => ['message' => 'Test'],
        ]);
        $savedNotification = $notificationsTable->save($notification);
        $this->assertNotFalse($savedNotification, 'Notification should be saved');
        $notificationId = $savedNotification->get('id');

        $otherUser = new Entity(['id' => 2]);
        $result = $this->Users->markNotificationAsRead($otherUser, $notificationId);

        $this->assertFalse($result);
        $saved = $notificationsTable->get($notificationId);
        $this->assertNull($saved->get('read_at'));
    }

    /**
     * Notifications are ordered latest first.
     *
     * @return void
     */
    public function testNotificationsOrderedLatestFirst(): void
    {
        $table = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $connection = $table->getConnection();
        foreach (
            [
            ['id' => 'aaaaaaaa-0000-4000-8000-000000000001', 'created' => '2024-01-01 10:00:00'],
            ['id' => 'ffffffff-0000-4000-8000-000000000002', 'created' => '2024-06-01 10:00:00'],
            ] as $row
        ) {
            $connection->insert('notifications', [
                'id' => $row['id'],
                'model' => 'Users',
                'foreign_key' => '1',
                'type' => TestDatabaseNotification::class,
                'data' => '{"message":"Ordered"}',
                'read_at' => null,
                'created' => $row['created'],
                'modified' => $row['created'],
            ]);
        }

        $user = $this->Users->get(1);

        $unread = $this->Users->unreadNotifications($user)->all()->toList();
        $this->assertSame('ffffffff-0000-4000-8000-000000000002', $unread[0]->id);

        $association = $this->Users->getAssociation('Notifications');
        $this->assertInstanceOf(HasMany::class, $association);
        $this->assertSame(
            ['Notifications.created' => 'DESC'],
            $association->getSort(),
        );
    }

    /**
     * Test markAllNotificationsAsRead marks all notifications as read
     *
     * @return void
     */
    public function testMarkAllNotificationsAsRead(): void
    {
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');

        $notification1 = $notificationsTable->newEntity([
            'type' => TestDatabaseNotification::class,
            'model' => 'Users',
            'foreign_key' => '1',
            'data' => ['message' => 'Test 1'],
        ]);
        $saved1 = $notificationsTable->save($notification1);
        $this->assertNotFalse($saved1, 'Notification 1 should be saved');

        $notification2 = $notificationsTable->newEntity([
            'type' => TestDatabaseNotification::class,
            'model' => 'Users',
            'foreign_key' => '1',
            'data' => ['message' => 'Test 2'],
        ]);
        $saved2 = $notificationsTable->save($notification2);
        $this->assertNotFalse($saved2, 'Notification 2 should be saved');

        $user = new Entity(['id' => 1]);
        $count = $this->Users->markAllNotificationsAsRead($user);

        $this->assertGreaterThanOrEqual(2, $count);

        $saved = $notificationsTable->find()
            ->where(['model' => 'Users', 'foreign_key' => '1', 'read_at IS NOT' => null])
            ->toArray();

        $this->assertGreaterThanOrEqual(2, count($saved));
    }

    /**
     * Test markAllNotificationsAsUnread marks all notifications as unread
     *
     * @return void
     */
    public function testMarkAllNotificationsAsUnread(): void
    {
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');

        foreach (['Test 1', 'Test 2'] as $message) {
            $notification = $notificationsTable->newEntity([
                'type' => TestDatabaseNotification::class,
                'model' => 'Users',
                'foreign_key' => '1',
                'data' => ['message' => $message],
                'read_at' => '2026-01-01 10:00:00',
            ]);
            $saved = $notificationsTable->save($notification);
            $this->assertNotFalse($saved, 'Notification should be saved');
        }

        $user = new Entity(['id' => 1]);
        $count = $this->Users->markAllNotificationsAsUnread($user);

        $this->assertGreaterThanOrEqual(2, $count);
        $readCount = $notificationsTable->find()
            ->where(['model' => 'Users', 'foreign_key' => '1', 'read_at IS NOT' => null])
            ->count();
        $this->assertEquals(0, $readCount);
    }

    /**
     * Test notifications returns all notifications for the entity, latest first
     *
     * @return void
     */
    public function testNotificationsReturnsAllForEntityLatestFirst(): void
    {
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');

        $ids = [];
        foreach (['2026-01-01 10:00:00', '2026-01-02 10:00:00'] as $created) {
            $notification = $notificationsTable->newEntity([
                'type' => TestDatabaseNotification::class,
                'model' => 'Users',
                'foreign_key' => '1',
                'data' => ['message' => 'Test'],
            ]);
            $saved = $notificationsTable->save($notification);
            $this->assertNotFalse($saved, 'Notification should be saved');
            $notificationsTable->updateAll(
                ['created' => $created, 'modified' => $created],
                ['id' => $saved->get('id')],
            );
            $ids[] = $saved->get('id');
        }

        $other = $notificationsTable->newEntity([
            'type' => TestDatabaseNotification::class,
            'model' => 'Users',
            'foreign_key' => '2',
            'data' => ['message' => 'Other owner'],
        ]);
        $this->assertNotFalse($notificationsTable->save($other));

        $user = new Entity(['id' => 1]);
        $foundIds = $this->Users->notifications($user)->all()->extract('id')->toArray();

        $this->assertEquals([$ids[1], $ids[0]], $foundIds);
    }

    /**
     * Test unreadNotifications returns query for unread notifications
     *
     * @return void
     */
    public function testUnreadNotifications(): void
    {
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');

        $notification1 = $notificationsTable->newEntity([
            'type' => TestDatabaseNotification::class,
            'model' => 'Users',
            'foreign_key' => '1',
            'data' => ['message' => 'Test 1'],
        ]);
        $saved1 = $notificationsTable->save($notification1);
        $this->assertNotFalse($saved1, 'Notification 1 should be saved');
        $unreadId = $saved1->get('id');

        $notification2 = $notificationsTable->newEntity([
            'type' => TestDatabaseNotification::class,
            'model' => 'Users',
            'foreign_key' => '1',
            'data' => ['message' => 'Test 2'],
            'read_at' => new DateTime(),
        ]);
        $saved2 = $notificationsTable->save($notification2);
        $this->assertNotFalse($saved2, 'Notification 2 should be saved');

        $user = new Entity(['id' => 1]);
        $query = $this->Users->unreadNotifications($user);
        $results = $query->toArray();

        $unreadIds = array_map(fn($n) => $n->get('id'), $results);
        $this->assertContains($unreadId, $unreadIds);
    }

    /**
     * Test readNotifications returns query for read notifications
     *
     * @return void
     */
    public function testReadNotifications(): void
    {
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');

        $notification1 = $notificationsTable->newEntity([
            'type' => TestDatabaseNotification::class,
            'model' => 'Users',
            'foreign_key' => '1',
            'data' => ['message' => 'Test 1'],
        ]);
        $saved1 = $notificationsTable->save($notification1);
        $this->assertNotFalse($saved1, 'Notification 1 should be saved');

        $notification2 = $notificationsTable->newEntity([
            'type' => TestDatabaseNotification::class,
            'model' => 'Users',
            'foreign_key' => '1',
            'data' => ['message' => 'Test 2'],
            'read_at' => new DateTime(),
        ]);
        $saved2 = $notificationsTable->save($notification2);
        $this->assertNotFalse($saved2, 'Notification 2 should be saved');
        $readId = $saved2->get('id');

        $user = new Entity(['id' => 1]);
        $query = $this->Users->readNotifications($user);
        $results = $query->toArray();

        $readIds = array_map(fn($n) => $n->get('id'), $results);
        $this->assertContains($readId, $readIds);
    }
}
