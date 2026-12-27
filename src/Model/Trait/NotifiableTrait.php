<?php
declare(strict_types=1);

namespace Crustum\Notification\Model\Trait;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\Utility\Inflector;
use Crustum\Notification\Model\Table\NotificationsTable;
use Crustum\Notification\Notification;
use Crustum\Notification\NotificationManager;

/**
 * Notifiable Trait
 *
 * Provides notification methods for tables. Use this trait in your table class
 * along with the NotifiableBehavior for association creation.
 *
 * Usage:
 * ```
 * use Crustum\Notification\Model\Trait\NotifiableTrait;
 *
 * class UsersTable extends Table
 * {
 *     use NotifiableTrait;
 *
 *     public function initialize(array $config): void
 *     {
 *         $this->addBehavior('Crustum/Notification.Notifiable');
 *     }
 * }
 * ```
 */
trait NotifiableTrait
{
    /**
     * Send a notification to the given entity
     *
     * The notification will be sent through all channels defined in the notification's via() method.
     * If the notification implements ShouldQueueInterface, it will be queued for async processing.
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity to notify
     * @param \Crustum\Notification\Notification $notification The notification instance
     * @return void
     */
    public function notify(EntityInterface $entity, Notification $notification): void
    {
        NotificationManager::send($entity, $notification);
    }

    /**
     * Send a notification immediately, bypassing the queue
     *
     * The notification will be sent immediately through the specified channels,
     * even if it implements ShouldQueueInterface.
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity to notify
     * @param \Crustum\Notification\Notification $notification The notification instance
     * @param array<string>|null $channels Optional array of channel names to send through
     * @return void
     */
    public function notifyNow(EntityInterface $entity, Notification $notification, ?array $channels = null): void
    {
        NotificationManager::sendNow($entity, $notification, $channels);
    }

    /**
     * Get the routing information for a given notification channel
     *
     * This method checks for a specific routing method on the entity first,
     * then falls back to default routing for known channels.
     *
     * @param object $entity The entity to get routing info for
     * @param string $channel The channel name (e.g., 'database', 'mail', 'slack')
     * @param \Crustum\Notification\Notification|null $notification The notification instance
     * @return mixed Routing information for the channel
     */
    public function routeNotificationFor(object $entity, string $channel, ?Notification $notification = null): mixed
    {
        $method = 'routeNotificationFor' . Inflector::camelize(str_replace('-', '_', $channel));

        if (is_callable([$entity, $method])) {
            return $entity->{$method}($notification);
        }

        if ($channel === 'database') {
            return $this->getAssociation('Notifications');
        }

        if ($channel === 'mail') {
            if ($entity instanceof EntityInterface) {
                $email = $entity->get('email');

                return is_string($email) && $email !== '' ? $email : null;
            }

            return isset($entity->email) && is_string($entity->email) && $entity->email !== ''
                ? $entity->email
                : null;
        }

        return null;
    }

    /**
     * Mark a notification as read for this entity
     *
     * @param object $entity The entity
     * @param string $notificationId The notification ID
     * @return bool True if marked as read
     */
    public function markNotificationAsRead(object $entity, string $notificationId): bool
    {
        if (!$entity instanceof EntityInterface) {
            return false;
        }

        /** @var \Crustum\Notification\Model\Table\NotificationsTable $notificationsTable */
        $notificationsTable = $this->getAssociation('Notifications')->getTarget();

        return $notificationsTable->markAsRead(
            $notificationId,
            $this->getAlias(),
            $this->ownerForeignKey($entity),
        );
    }

    /**
     * Mark all notifications as read for this entity
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity
     * @return int Number of notifications marked as read
     */
    public function markAllNotificationsAsRead(EntityInterface $entity): int
    {
        /** @var \Crustum\Notification\Model\Table\NotificationsTable $notificationsTable */
        $notificationsTable = $this->getAssociation('Notifications')->getTarget();

        return $notificationsTable->markAllAsRead(
            $this->getAlias(),
            $this->ownerForeignKey($entity),
        );
    }

    /**
     * Mark all notifications as unread for this entity
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity
     * @return int Number of notifications marked as unread
     */
    public function markAllNotificationsAsUnread(EntityInterface $entity): int
    {
        /** @var \Crustum\Notification\Model\Table\NotificationsTable $notificationsTable */
        $notificationsTable = $this->getAssociation('Notifications')->getTarget();

        return $notificationsTable->markAllAsUnread(
            $this->getAlias(),
            $this->ownerForeignKey($entity),
        );
    }

    /**
     * Get unread notifications query for this entity
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity
     * @return \Cake\ORM\Query\SelectQuery<\Crustum\Notification\Model\Entity\Notification>
     * @phpstan-return \Cake\ORM\Query\SelectQuery<\Crustum\Notification\Model\Entity\Notification>
     */
    public function unreadNotifications(EntityInterface $entity): SelectQuery
    {
        /** @var \Crustum\Notification\Model\Table\NotificationsTable $notificationsTable */
        $notificationsTable = $this->getAssociation('Notifications')->getTarget();

        /** @phpstan-var \Cake\ORM\Query\SelectQuery<\Crustum\Notification\Model\Entity\Notification> */
        return $notificationsTable
            ->find('forModel', model: $this->getAlias(), foreign_key: $this->ownerForeignKey($entity))
            ->find('unread')
            ->orderBy([$notificationsTable->aliasField('created') => 'DESC']);
    }

    /**
     * Get read notifications query for this entity
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity
     * @return \Cake\ORM\Query\SelectQuery<\Crustum\Notification\Model\Entity\Notification>
     * @phpstan-return \Cake\ORM\Query\SelectQuery<\Crustum\Notification\Model\Entity\Notification>
     */
    public function readNotifications(EntityInterface $entity): SelectQuery
    {
        /** @var \Crustum\Notification\Model\Table\NotificationsTable $notificationsTable */
        $notificationsTable = $this->getAssociation('Notifications')->getTarget();

        /** @phpstan-var \Cake\ORM\Query\SelectQuery<\Crustum\Notification\Model\Entity\Notification> */
        return $notificationsTable
            ->find('forModel', model: $this->getAlias(), foreign_key: $this->ownerForeignKey($entity))
            ->find('read')
            ->orderBy([$notificationsTable->aliasField('created') => 'DESC']);
    }

    /**
     * Encoded owner key for this table's primary key fields.
     *
     * @param \Cake\Datasource\EntityInterface $entity The owning entity
     * @return string Encoded foreign key value
     */
    protected function ownerForeignKey(EntityInterface $entity): string
    {
        $values = [];
        foreach ((array)$this->getPrimaryKey() as $field) {
            $values[] = $entity->get($field);
        }

        return NotificationsTable::encodeForeignKey($values);
    }
}
