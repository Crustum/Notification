<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Job;

use Cake\Datasource\EntityInterface;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\DtoNotificationInterface;
use Crustum\Notification\Notification;

/**
 * DTO-shaped notification reporting how many posts were contained.
 */
class TestContainedPostsNotification extends Notification implements DtoNotificationInterface
{
    /**
     * @param string $title Notification title
     */
    public function __construct(
        public string $title,
    ) {
    }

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
     * @return array<string, mixed>
     */
    public function toArray(EntityInterface|AnonymousNotifiable $notifiable): array
    {
        $posts = $notifiable->get('posts');

        return [
            'title' => $this->title,
            'posts_count' => is_iterable($posts) ? iterator_count($posts) : 0,
        ];
    }
}
