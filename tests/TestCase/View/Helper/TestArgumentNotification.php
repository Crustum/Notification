<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\View\Helper;

use Cake\Datasource\EntityInterface;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Notification;

/**
 * Test Notification requiring constructor arguments, with title/icon getters.
 */
class TestArgumentNotification extends Notification
{
    /**
     * @param int $postId Post ID
     */
    public function __construct(
        protected int $postId,
    ) {
    }

    /**
     * Get channels
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The notifiable entity
     * @return array<string>
     */
    public function via(EntityInterface|AnonymousNotifiable $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get title
     *
     * @return string
     */
    public function getTitle(): string
    {
        return 'Argument Title';
    }

    /**
     * Get icon
     *
     * @return string
     */
    public function getIcon(): string
    {
        return 'argument-icon';
    }
}
