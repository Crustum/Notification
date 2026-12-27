<?php
declare(strict_types=1);

namespace Crustum\Notification\Channel;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Association;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Model\Table\NotificationsTable;
use Crustum\Notification\Notification;

/**
 * Database Channel
 *
 * Stores notifications in the database for later retrieval.
 * Does NOT send real-time notifications - only persists to database.
 *
 * @uses \Cake\ORM\Locator\LocatorAwareTrait
 */
class DatabaseChannel implements ChannelInterface
{
    use LocatorAwareTrait;

    /**
     * Configuration for the channel
     *
     * @var array<string, mixed>
     */
    protected array $config;

    /**
     * Constructor
     *
     * @param array<string, mixed> $config Channel configuration
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    /**
     * Send the given notification by storing it in the database
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity receiving the notification
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @return \Cake\Datasource\EntityInterface|null The saved notification entity, or null if AnonymousNotifiable
     * @throws \Cake\ORM\Exception\PersistenceFailedException When the notification cannot be persisted
     */
    public function send(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): mixed
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return null;
        }

        $notificationsTable = $this->resolveTargetTable($notifiable, $notification);

        $entity = $notificationsTable->newEntity($this->buildPayload($notifiable, $notification));
        if ($notification->getId()) {
            $entity->set('id', $notification->getId());
        }

        $saved = $notificationsTable->saveOrFail($entity);

        if ($saved->get('id') && $saved->get('id') !== $notification->getId()) {
            $notification->setId($saved->get('id'));
        }

        return $saved;
    }

    /**
     * Resolve the table notifications are written to.
     *
     * A custom `routeNotificationForDatabase()` on the entity may return
     * a table, an association, or a table alias string; otherwise the
     * plugin notifications table is used.
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity receiving the notification
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @return \Cake\ORM\Table The resolved target table
     */
    protected function resolveTargetTable(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): Table
    {
        if (is_callable([$notifiable, 'routeNotificationForDatabase'])) {
            $route = $notifiable->routeNotificationForDatabase($notification);
            if ($route instanceof Table) {
                return $route;
            }
            if ($route instanceof Association) {
                return $route->getTarget();
            }
            if (is_string($route) && $route !== '') {
                return $this->getTableLocator()->get($route);
            }
        }

        /** @var \Crustum\Notification\Model\Table\NotificationsTable $notificationsTable */
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');

        return $notificationsTable;
    }

    /**
     * Build the notification payload for database storage
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity receiving the notification
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @return array<string, mixed> The notification payload
     */
    protected function buildPayload(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): array
    {
        $modelName = $notifiable->getSource();
        $table = $this->getTableLocator()->get($modelName);
        $primaryKeyFields = (array)$table->getPrimaryKey();
        $primaryKeyValues = [];
        foreach ($primaryKeyFields as $field) {
            $primaryKeyValues[] = $notifiable->get($field);
        }
        $data = $this->getData($notifiable, $notification);

        return [
            'id' => $notification->getId(),
            'model' => $modelName,
            'foreign_key' => NotificationsTable::encodeForeignKey($primaryKeyValues),
            'type' => $notification::class,
            'data' => $data,
            'read_at' => null,
        ];
    }

    /**
     * Get the notification data for database storage
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity receiving the notification
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @return array<string, mixed> The notification data
     */
    protected function getData(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): array
    {
        $result = $notification->toDatabase($notifiable);

        if (is_array($result)) {
            return $result;
        }

        return $result->toArray();
    }
}
