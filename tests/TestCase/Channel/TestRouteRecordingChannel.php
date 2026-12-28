<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Channel;

use Cake\Datasource\EntityInterface;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Channel\ChannelInterface;
use Crustum\Notification\Notification;

/**
 * Channel double recording the route resolved for its configured channel name.
 */
class TestRouteRecordingChannel implements ChannelInterface
{
    public mixed $lastRoute = null;

    public int $callCount = 0;

    /**
     * @param array<string, mixed> $config Channel configuration
     */
    public function __construct(
        protected array $config = [],
    ) {
    }

    /**
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable Entity
     * @param \Crustum\Notification\Notification $notification Notification
     * @return mixed Recorded route
     */
    public function send(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): mixed
    {
        $this->callCount++;
        $channel = (string)($this->config['channelName'] ?? 'sms');
        $this->lastRoute = $notifiable instanceof AnonymousNotifiable
            ? $notifiable->routeNotificationFor($channel, $notification)
            : null;

        return $this->lastRoute;
    }
}
