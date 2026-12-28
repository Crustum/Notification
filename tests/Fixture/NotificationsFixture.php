<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;
use Override;

/**
 * Notifications Fixture
 *
 * Provides test data for notification-related tests
 */
class NotificationsFixture extends TestFixture
{
    /**
     * Import table schema from the notifications table
     *
     * @var array<string, mixed>
     */
    public array $import = ['table' => 'notifications'];

    /**
     * @inheritDoc
     */
    #[Override]
    public function init(): void
    {
        parent::init();

        $this->schema->setColumnType('data', 'json');
    }

    /**
     * Test records
     *
     * @var array<array<string, mixed>>
     */
    #[Override]
    public array $records = [
        [
            'id' => 'a1111111-1111-4111-8111-111111111111',
            'model' => 'Users',
            'foreign_key' => 'user-uuid-1',
            'type' => 'App\\Notification\\WelcomeNotification',
            'data' => ['message' => 'Welcome to our app!'],
            'read_at' => '2025-10-12 10:00:00',
            'created' => '2025-10-12 09:00:00',
            'modified' => '2025-10-12 10:00:00',
        ],
        [
            'id' => 'b2222222-2222-4222-8222-222222222222',
            'model' => 'Users',
            'foreign_key' => 'user-uuid-1',
            'type' => 'App\\Notification\\MessageNotification',
            'data' => ['message' => 'You have a new message'],
            'read_at' => null,
            'created' => '2025-10-13 08:00:00',
            'modified' => '2025-10-13 08:00:00',
        ],
        [
            'id' => 'c3333333-3333-4333-8333-333333333333',
            'model' => 'Posts',
            'foreign_key' => 'post-id-1',
            'type' => 'App\\Notification\\CommentNotification',
            'data' => ['message' => 'New comment on your post'],
            'read_at' => null,
            'created' => '2025-10-13 09:30:00',
            'modified' => '2025-10-13 09:30:00',
        ],
    ];
}
