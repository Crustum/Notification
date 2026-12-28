<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Job;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\DtoNotificationInterface;
use Crustum\Notification\Notification;
use JsonSerializable;
use TestApp\Model\Entity\User;

/**
 * Custom-mapping DTO notification carrying a user entity by id.
 */
class TestDtoUserNotification extends Notification implements DtoNotificationInterface, JsonSerializable
{
    /**
     * @param \TestApp\Model\Entity\User $user Contained user
     */
    public function __construct(
        public User $user,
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
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['userId' => $this->user->get('id')];
    }

    /**
     * @param array<string, mixed> $data Queue data
     * @param bool $nested Whether the data is nested inside another DTO
     * @return self
     */
    public static function createFromArray(array $data, bool $nested = false): self
    {
        /** @var \TestApp\Model\Table\UsersTable $users */
        $users = FactoryLocator::get('Table')->get('Users');
        $user = $users->get($data['userId']);

        return new self($user);
    }

    /**
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
     * @return array<string, mixed>
     */
    public function toArray(EntityInterface|AnonymousNotifiable $notifiable): array
    {
        return [
            'contained_id' => $this->user->get('id'),
            'contained_name' => $this->user->get('username'),
        ];
    }
}
