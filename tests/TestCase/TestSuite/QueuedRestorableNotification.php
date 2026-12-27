<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\TestSuite;

use Cake\Datasource\EntityInterface;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Notification;
use Crustum\Notification\ShouldQueueInterface;

/**
 * Queued notification whose serialization round-trip is observable.
 */
class QueuedRestorableNotification extends Notification implements ShouldQueueInterface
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
    public function __serialize(): array
    {
        return ['value' => $this->value . '-serialized'];
    }

    /**
     * @param array<string, string> $data Serialized data
     * @return void
     */
    public function __unserialize(array $data): void
    {
        $this->value = $data['value'] . '-restored';
    }
}
