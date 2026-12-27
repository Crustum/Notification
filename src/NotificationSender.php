<?php
declare(strict_types=1);

namespace Crustum\Notification;

use BackedEnum;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventDispatcherTrait;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Queue\QueueManager;
use Cake\Utility\Inflector;
use Cake\Utility\Text;
use Crustum\Notification\Channel\ChannelInterface;
use Crustum\Notification\Event\NotificationFailedEvent;
use Crustum\Notification\Event\NotificationSendingEvent;
use Crustum\Notification\Event\NotificationSentEvent;
use Crustum\Notification\Event\NotificationSkippedEvent;
use Crustum\Notification\Job\SendQueuedNotificationJob;
use Throwable;
use UnitEnum;

/**
 * Notification Sender
 *
 * Handles the logic of dispatching notifications to entities through channels.
 * Manages locale switching, event dispatching, and queue/immediate sending logic.
 *
 * @uses \Cake\ORM\Locator\LocatorAwareTrait
 */
class NotificationSender
{
    use EventDispatcherTrait;
    use LocatorAwareTrait;

    /**
     * Locale for notifications
     *
     * @var string|null
     */
    protected ?string $locale;

    /**
     * Whether a notification failed event has been dispatched for the current channel send
     *
     * Set when a `Model.Notification.failed` event is dispatched through
     * this sender's event manager during a channel send, so the sender
     * does not dispatch it a second time from its catch block.
     *
     * @var bool
     */
    protected bool $failedEventWasDispatched = false;

    /**
     * Constructor
     *
     * @param string|null $locale Optional locale for notifications
     */
    public function __construct(?string $locale = null)
    {
        $this->locale = $locale;
        $this->getEventManager()->on('Model.Notification.failed', function (): void {
            $this->failedEventWasDispatched = true;
        });
    }

    /**
     * Set the locale to be used when sending notifications
     *
     * @param string|null $locale Locale code, or null to clear
     * @return $this
     */
    public function locale(?string $locale)
    {
        $this->locale = $locale;

        return $this;
    }

    /**
     * Get the locale currently carried by this sender
     *
     * @return string|null Locale code, or null when unset
     */
    public function getLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * Mark the notification failed event as dispatched for the current channel send
     *
     * Call this from a channel that dispatches `Model.Notification.failed`
     * itself before throwing, so the sender does not dispatch it again.
     *
     * @return void
     */
    public function markFailedEventDispatched(): void
    {
        $this->failedEventWasDispatched = true;
    }

    /**
     * Send notification to notifiables
     *
     * If notification implements ShouldQueueInterface, it will be queued.
     * Otherwise, it will be sent immediately.
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable|iterable<\Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable> $notifiables The entity or entities to notify
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @return void
     */
    public function send(EntityInterface|AnonymousNotifiable|iterable $notifiables, Notification $notification): void
    {
        if ($notification instanceof ShouldQueueInterface) {
            $this->queueNotification($notifiables, $notification);

            return;
        }

        $this->sendNow($notifiables, $notification);
    }

    /**
     * Send notification immediately
     *
     * Sends the notification immediately through all specified channels,
     * bypassing the queue even if notification implements ShouldQueueInterface.
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable|iterable<\Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable> $notifiables The entity or entities to notify
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @param array<string>|null $channels Optional channels to use
     * @return void
     */
    public function sendNow(EntityInterface|AnonymousNotifiable|iterable $notifiables, Notification $notification, ?array $channels = null): void
    {
        $notifiables = $this->formatNotifiables($notifiables);

        $original = clone $notification;

        foreach ($notifiables as $notifiable) {
            $viaChannels = $this->normalizeChannels($channels ?: $original->via($notifiable));

            if ($viaChannels === []) {
                continue;
            }

            $this->withLocale(
                $this->preferredLocale($notifiable, $original),
                function () use ($viaChannels, $notifiable, $original): void {
                    $notificationId = Text::uuid();

                    foreach ($viaChannels as $channel) {
                        $notificationClone = clone $original;
                        $this->sendToNotifiable($notifiable, $notificationId, $notificationClone, $channel);
                    }
                },
            );
        }
    }

    /**
     * Send notification to a single notifiable via a specific channel
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity to notify
     * @param string $id Unique notification ID
     * @param \Crustum\Notification\Notification $notification The notification instance
     * @param string $channel The channel name
     * @return mixed Channel send response, or null when sending was skipped
     * @throws \Throwable When the channel fails to send the notification
     */
    protected function sendToNotifiable(EntityInterface|AnonymousNotifiable $notifiable, string $id, Notification $notification, string $channel): mixed
    {
        if ($channel === 'database' && $notifiable instanceof AnonymousNotifiable) {
            return null;
        }

        if (!$notification->getId()) {
            $notification->setId($id);
        }

        if (!$this->shouldSendNotification($notifiable, $notification, $channel)) {
            $this->getEventManager()->dispatch(
                new NotificationSkippedEvent($notifiable, $notification, $channel, $this),
            );

            return null;
        }

        try {
            $channelInstance = NotificationManager::channel($channel);
            $response = $channelInstance->send($notifiable, $notification);
        } catch (Throwable $throwable) {
            if (!$this->failedEventWasDispatched) {
                $this->getEventManager()->dispatch(
                    new NotificationFailedEvent($notifiable, $notification, $channel, $throwable, $this),
                );
            }

            throw $throwable;
        } finally {
            $this->failedEventWasDispatched = false;
        }

        if (method_exists($notification, 'afterSending')) {
            $notification->afterSending($notifiable, $channel, $response);
        }

        $this->getEventManager()->dispatch(
            new NotificationSentEvent($notifiable, $notification, $channel, $response, $this),
        );

        return $response;
    }

    /**
     * Determine if notification should be sent
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity to notify
     * @param \Crustum\Notification\Notification $notification The notification instance
     * @param string $channel The channel name
     * @return bool True if notification should be sent
     */
    protected function shouldSendNotification(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification, string $channel): bool
    {
        if (!$notification->shouldSend($notifiable, $channel)) {
            return false;
        }

        $event = new NotificationSendingEvent($notifiable, $notification, $channel, $this);
        $this->getEventManager()->dispatch($event);

        if ($event->isStopped() || $event->getResult() === false) {
            return false;
        }

        return true;
    }

    /**
     * Format notifiables into a consistent iterable format
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable|iterable<\Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable> $notifiables The entity or entities to notify
     * @return iterable<\Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable> Normalized iterable of notifiables
     */
    protected function formatNotifiables(EntityInterface|AnonymousNotifiable|iterable $notifiables): iterable
    {
        if (!is_iterable($notifiables)) {
            return [$notifiables];
        }

        return $notifiables;
    }

    /**
     * Normalize a channel selection to channel name strings.
     *
     * Accepts a single channel name, a list of names or enum cases,
     * and drops empty entries.
     *
     * @param array<string|\UnitEnum>|string|null $channels Channel selection
     * @return array<string>
     */
    protected function normalizeChannels(array|string|null $channels): array
    {
        $normalized = [];
        foreach ((array)$channels as $channel) {
            if ($channel instanceof BackedEnum) {
                $channel = (string)$channel->value;
            } elseif ($channel instanceof UnitEnum) {
                $channel = $channel->name;
            }
            if ($channel === '') {
                continue;
            }
            $normalized[] = $channel;
        }

        return $normalized;
    }

    /**
     * Get the preferred locale for the notification
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity to notify
     * @param \Crustum\Notification\Notification $notification The notification instance
     * @return string|null The preferred locale
     */
    protected function preferredLocale(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): ?string
    {
        if ($notification->getLocale()) {
            return $notification->getLocale();
        }

        if ($this->locale) {
            return $this->locale;
        }

        if (method_exists($notifiable, 'preferredLocale')) {
            return $notifiable->preferredLocale();
        }

        if (method_exists($notifiable, 'getPreferredLocale')) {
            return $notifiable->getPreferredLocale();
        }

        if ($notifiable instanceof EntityInterface) {
            $locale = $notifiable->get('preferred_locale') ?? $notifiable->get('preferredLocale');
            if (is_string($locale) && $locale !== '') {
                return $locale;
            }
        }

        return null;
    }

    /**
     * Queue notification instances for later processing
     *
     * Optional per-channel overrides on the notification:
     * - `viaConnections(): array<string, string>` maps channel → queue config name
     * - `viaQueues(): array<string, string>` maps channel → queue name
     *
     * Missing map entries fall back to the notification's `onConnection` / `onQueue` values.
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable|iterable<\Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable> $notifiables The entities to notify
     * @param \Crustum\Notification\Notification $notification The notification to queue
     * @return void
     */
    protected function queueNotification(EntityInterface|AnonymousNotifiable|iterable $notifiables, Notification $notification): void
    {
        $notifiables = $this->formatNotifiables($notifiables);
        $original = clone $notification;
        $pushes = [];

        foreach ($notifiables as $notifiable) {
            if (!$notifiable instanceof EntityInterface) {
                continue;
            }

            $notificationId = Text::uuid();
            $viaChannels = $this->normalizeChannels($original->via($notifiable));

            if ($viaChannels === []) {
                continue;
            }

            foreach ($viaChannels as $channel) {
                $queuedNotification = clone $original;

                if (!$queuedNotification->getId()) {
                    $queuedNotification->setId($notificationId);
                }

                if ($this->locale !== null && !$queuedNotification->getLocale()) {
                    $queuedNotification->locale($this->locale);
                }

                $table = $this->getTableLocator()->get($notifiable->getSource());
                $primaryKeyField = $table->getPrimaryKey();
                if (is_array($primaryKeyField)) {
                    $primaryKeyField = $primaryKeyField[0];
                }

                $jobData = [
                    'notifiableModel' => $notifiable->getSource(),
                    'notifiableForeignKey' => (string)$notifiable->get($primaryKeyField),
                    'notification' => serialize($queuedNotification),
                    'channels' => [$channel],
                    'failOnTimeout' => $queuedNotification->shouldFailOnTimeout(),
                    'countCrashesAsExceptions' => $queuedNotification->shouldCountCrashesAsExceptions(),
                ];

                $connection = $queuedNotification->getConnection();
                if (method_exists($queuedNotification, 'viaConnections')) {
                    $connection = $queuedNotification->viaConnections()[$channel] ?? $connection;
                }

                $queue = $queuedNotification->getQueue();
                if (method_exists($queuedNotification, 'viaQueues')) {
                    $queue = $queuedNotification->viaQueues()[$channel] ?? $queue;
                }

                $options = [];
                if ($queue !== null) {
                    $options['queue'] = $queue;
                }

                if ($connection) {
                    $options['config'] = $connection;
                }

                if ($queuedNotification->getDelay()) {
                    $options['delay'] = $queuedNotification->getDelay();
                }

                $pushes[] = [$jobData, $options];
            }
        }

        $pushJobs = static function () use ($pushes): void {
            foreach ($pushes as [$jobData, $options]) {
                QueueManager::push(
                    SendQueuedNotificationJob::class,
                    $jobData,
                    $options,
                );
            }
        };

        if ($original->shouldDispatchAfterCommit()) {
            $dbConnection = ConnectionManager::get('default');
            if ($dbConnection instanceof Connection) {
                $dbConnection->afterCommit($pushJobs);

                return;
            }
        }

        $pushJobs();
    }

    /**
     * Execute callback with specific locale
     *
     * @param string|null $locale The locale to use
     * @param callable $callback The callback to execute
     * @return void
     */
    protected function withLocale(?string $locale, callable $callback): void
    {
        if ($locale === null) {
            $callback();

            return;
        }

        $original = I18n::getLocale();
        I18n::setLocale($locale);

        try {
            $callback();
        } finally {
            I18n::setLocale($original);
        }
    }

    /**
     * Get the routing information for a given notification channel
     *
     * Checks for a channel-specific routing method on the notifiable entity.
     * For example, for the 'telegram' channel, it looks for a method named
     * 'routeNotificationForTelegram()' on the entity.
     *
     * This allows entities to define custom routing logic for different channels:
     * - telegram → routeNotificationForTelegram()
     * - slack → routeNotificationForSlack()
     * - twilio → routeNotificationForTwilio()
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity to notify
     * @param \UnitEnum|string $channel The channel name, enum case, or channel class name
     * @param \Crustum\Notification\Notification|null $notification The notification instance, when available
     * @return mixed The routing information, or null if not available
     */
    public function getRoutingInfo(EntityInterface|AnonymousNotifiable $notifiable, UnitEnum|string $channel, ?Notification $notification = null): mixed
    {
        $channelName = $this->normalizeRoutingChannelName($channel);

        if ($notifiable instanceof AnonymousNotifiable) {
            return $notifiable->routeNotificationFor($channelName, $notification);
        }

        $method = 'routeNotificationFor' . Inflector::camelize(str_replace('-', '_', $channelName));

        if (is_callable([$notifiable, $method])) {
            return $notifiable->{$method}($notification);
        }

        return null;
    }

    /**
     * Normalize a channel reference to its channel name.
     *
     * Enum cases resolve to their value or name, and channel class
     * names to the name the manager registers them under.
     *
     * @param \UnitEnum|string $channel Channel reference
     * @return string
     */
    protected function normalizeRoutingChannelName(UnitEnum|string $channel): string
    {
        if ($channel instanceof BackedEnum) {
            return (string)$channel->value;
        }
        if ($channel instanceof UnitEnum) {
            return $channel->name;
        }
        if (class_exists($channel) && is_subclass_of($channel, ChannelInterface::class)) {
            $parts = explode('\\', $channel);
            $shortName = end($parts);

            return strtolower(str_replace('Channel', '', $shortName));
        }

        return $channel;
    }
}
