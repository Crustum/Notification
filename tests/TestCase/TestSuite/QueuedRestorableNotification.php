<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\TestSuite;

use Cake\Datasource\EntityInterface;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\DtoNotificationInterface;
use Crustum\Notification\Notification;
use Crustum\Notification\ShouldQueueInterface;
use JsonSerializable;

/**
 * Queued DTO notification whose queue round-trip is observable.
 */
class QueuedRestorableNotification extends Notification implements ShouldQueueInterface, DtoNotificationInterface, JsonSerializable
{
    public string $value = 'original';

    /**
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
     * @return array<string>
     */
    public function via(EntityInterface|AnonymousNotifiable $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string>
     */
    public function jsonSerialize(): array
    {
        return ['value' => $this->value . '-serialized'];
    }

    /**
     * @param array<string, mixed> $data Queue data
     * @param bool $nested Whether the data is nested inside another DTO
     * @return self
     */
    public static function createFromArray(array $data, bool $nested = false): self
    {
        $notification = new self();
        $notification->value = ($data['value'] ?? '') . '-restored';

        return $notification;
    }
}
