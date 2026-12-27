<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Job;

use Cake\Datasource\EntityInterface;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\DtoNotificationInterface;
use Crustum\Notification\Notification;

/**
 * DTO-shaped notification with a nested DTO property.
 */
class TestNestedDtoNotification extends Notification implements DtoNotificationInterface
{
    /**
     * @param string $title Notification title
     * @param \Crustum\Notification\Test\TestCase\Job\TestAddressDto $address Postal address
     */
    public function __construct(
        public string $title,
        public TestAddressDto $address,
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
        return [
            'title' => $this->title,
            'city' => $this->address->city,
            'zip' => $this->address->zip,
        ];
    }
}
