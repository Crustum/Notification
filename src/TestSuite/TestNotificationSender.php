<?php
declare(strict_types=1);

namespace Crustum\Notification\TestSuite;

use Cake\Datasource\EntityInterface;
use Cake\Queue\Dto\DtoManager;
use Cake\Utility\Text;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Notification;
use Crustum\Notification\NotificationManager;
use Crustum\Notification\NotificationSender;
use Crustum\Notification\ShouldQueueInterface;

/**
 * Test Notification Sender
 *
 * Captures notifications instead of sending them for testing purposes.
 * Similar to TestEmailTransport for email testing.
 *
 * Usage:
 * ```
 * // In test setup
 * TestNotificationSender::replaceAllSenders();
 *
 * // Send notifications as normal
 * $user->notify(new InvoicePaid($invoice));
 *
 * // Make assertions
 * $notifications = TestNotificationSender::getNotifications();
 * ```
 *
 * @phpstan-consistent-constructor
 */
final class TestNotificationSender extends NotificationSender
{
    /**
     * Captured notifications
     *
     * @var array<array<string, mixed>>
     */
    protected static array $notifications = [];

    /**
     * Whether queued notifications are captured after a serialize/restore round-trip
     *
     * @var bool
     */
    protected static bool $serializeAndRestore = false;

    /**
     * Send notification by capturing it instead of actually sending
     *
     * Overrides parent to store notification data instead of sending.
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable|iterable<\Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable> $notifiables The entity or entities to notify
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @return void
     */
    public function send(EntityInterface|AnonymousNotifiable|iterable $notifiables, Notification $notification): void
    {
        $notifiables = $this->formatNotifiables($notifiables);

        foreach ($notifiables as $notifiable) {
            $viaChannels = $this->filterChannels($notification, $notifiable, $this->normalizeChannels($notification->via($notifiable)));

            if ($viaChannels === []) {
                continue;
            }

            self::$notifications[] = [
                'notifiable' => $notifiable,
                'notifiable_class' => $notifiable::class,
                'notifiable_id' => $this->getNotifiableKey($notifiable),
                'notification' => $this->captureNotification($notification),
                'notification_class' => $notification::class,
                'channels' => $viaChannels,
                'locale' => $this->preferredLocale($notifiable, $notification),
                'timestamp' => time(),
                'queued' => $notification instanceof ShouldQueueInterface,
            ];
        }
    }

    /**
     * Send notification immediately by capturing it
     *
     * For testing purposes, this behaves the same as send().
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable|iterable<\Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable> $notifiables The entity or entities to notify
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @param array<string>|null $channels Optional array of specific channels to use
     * @return void
     */
    public function sendNow(EntityInterface|AnonymousNotifiable|iterable $notifiables, Notification $notification, ?array $channels = null): void
    {
        $notifiables = $this->formatNotifiables($notifiables);

        foreach ($notifiables as $notifiable) {
            $viaChannels = $this->filterChannels($notification, $notifiable, $this->normalizeChannels($channels ?: $notification->via($notifiable)));

            if ($viaChannels === []) {
                continue;
            }

            self::$notifications[] = [
                'notifiable' => $notifiable,
                'notifiable_class' => $notifiable::class,
                'notifiable_id' => $this->getNotifiableKey($notifiable),
                'notification' => $this->captureNotification($notification),
                'notification_class' => $notification::class,
                'channels' => $viaChannels,
                'locale' => $this->preferredLocale($notifiable, $notification),
                'timestamp' => time(),
                'queued' => false,
            ];
        }
    }

    /**
     * Drop channels vetoed by the notification's shouldSend() check.
     *
     * @param \Crustum\Notification\Notification $notification The notification instance
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity to notify
     * @param array<string> $channels Candidate channels
     * @return array<string>
     */
    protected function filterChannels(Notification $notification, EntityInterface|AnonymousNotifiable $notifiable, array $channels): array
    {
        return array_values(array_filter(
            $channels,
            fn(string $channel): bool => $notification->shouldSend($notifiable, $channel),
        ));
    }

    /**
     * Replace notification sender with test sender
     *
     * Similar to TestEmailTransport::replaceAllTransports()
     *
     * @return void
     */
    public static function replaceAllSenders(): void
    {
        NotificationManager::configureSender(self::class);
    }

    /**
     * Get all captured notifications
     *
     * @return array<array<string, mixed>>
     */
    public static function getNotifications(): array
    {
        return self::$notifications;
    }

    /**
     * Clear all captured notifications
     *
     * Also resets the serialize/restore simulation to off.
     *
     * @return void
     */
    public static function clearNotifications(): void
    {
        self::$notifications = [];
        self::$serializeAndRestore = false;
    }

    /**
     * Specify if queued notifications should be serialized and restored
     * when captured, simulating the queue round-trip.
     *
     * @param bool $serializeAndRestore Whether to simulate the round-trip
     * @return void
     */
    public static function serializeAndRestore(bool $serializeAndRestore = true): void
    {
        self::$serializeAndRestore = $serializeAndRestore;
    }

    /**
     * Prepare the clone stored for a captured notification.
     *
     * Queued notifications optionally round-trip through serialization
     * first, so assertions see the restored form the worker would get.
     *
     * @param \Crustum\Notification\Notification $notification Notification to capture
     * @return \Crustum\Notification\Notification
     */
    protected function captureNotification(Notification $notification): Notification
    {
        $captured = clone $notification;

        if (self::$serializeAndRestore && $captured instanceof ShouldQueueInterface) {
            $captured = DtoManager::deserialize(
                $this->extractNotificationData($captured),
                $captured::class,
            );
        }

        if (!$captured->getId()) {
            $captured->setId(Text::uuid());
        }

        return $captured;
    }

    /**
     * Get unique key for a notifiable entity
     *
     * For EntityInterface: Returns primary key value (e.g., "123")
     * For AnonymousNotifiable: Returns object hash with prefix
     * For other objects: Returns object hash
     *
     * @param object $notifiable The notifiable entity
     * @return string Unique identifier string
     */
    protected function getNotifiableKey(object $notifiable): string
    {
        return NotifiableKey::resolve($notifiable, $this->getTableLocator());
    }

    /**
     * Get notifications for a specific notifiable and notification class
     *
     * @param object $notifiable The notifiable entity
     * @param string $notificationClass Notification class name
     * @return array<array<string, mixed>>
     */
    public static function getNotificationsFor(object $notifiable, string $notificationClass): array
    {
        return array_filter(
            self::getNotificationsForNotifiable($notifiable),
            fn(array $n): bool => $n['notification_class'] === $notificationClass,
        );
    }

    /**
     * Get notifications captured for a specific notifiable, any class
     *
     * @param object $notifiable The notifiable entity
     * @return array<array<string, mixed>>
     */
    public static function getNotificationsForNotifiable(object $notifiable): array
    {
        $notifiableClass = $notifiable::class;
        $notifiableId = (new self())->getNotifiableKey($notifiable);

        return array_filter(
            self::$notifications,
            fn(array $n): bool => $n['notifiable_class'] === $notifiableClass &&
                $n['notifiable_id'] === $notifiableId,
        );
    }

    /**
     * Get notifications sent through a specific channel
     *
     * @param string $channel Channel name
     * @return array<array<string, mixed>>
     */
    public static function getNotificationsByChannel(string $channel): array
    {
        return array_filter(
            self::$notifications,
            fn(array $n): bool => in_array($channel, $n['channels']),
        );
    }

    /**
     * Get notifications of a specific class
     *
     * @param string $notificationClass Notification class name
     * @return array<array<string, mixed>>
     */
    public static function getNotificationsByClass(string $notificationClass): array
    {
        return array_filter(
            self::$notifications,
            fn(array $n): bool => $n['notification_class'] === $notificationClass,
        );
    }

    /**
     * Get on-demand notifications (sent to AnonymousNotifiable)
     *
     * @return array<array<string, mixed>>
     */
    public static function getOnDemandNotifications(): array
    {
        return array_filter(
            self::$notifications,
            fn(array $n): bool => $n['notifiable'] instanceof AnonymousNotifiable,
        );
    }
}
