<?php
declare(strict_types=1);

namespace Crustum\Notification;

use BackedEnum;
use Cake\Core\StaticConfigTrait;
use Cake\Datasource\EntityInterface;
use Crustum\Notification\Channel\ChannelInterface;
use Crustum\Notification\Channel\DatabaseChannel;
use Crustum\Notification\Channel\MailChannel;
use Crustum\Notification\Registry\ChannelRegistry;
use InvalidArgumentException;
use UnitEnum;

/**
 * Notification Manager
 *
 * Static facade for managing notification channels and sending notifications.
 * Uses ChannelRegistry to load and manage channel instances.
 *
 * Usage:
 * ```
 * // Configure channels
 * NotificationManager::setConfig('database', [
 *     'className' => DatabaseChannel::class,
 * ]);
 *
 * // Send notification
 * NotificationManager::send($user, new WelcomeNotification());
 *
 * // Get channel instance
 * $channel = NotificationManager::channel('database');
 * ```
 */
class NotificationManager
{
    use StaticConfigTrait;

    /**
     * Notification Channel Registry used for creating and using channel instances
     *
     * @var \Crustum\Notification\Registry\ChannelRegistry
     */
    protected static ChannelRegistry $registry;

    /**
     * Locale for notifications
     *
     * @var string|null
     */
    protected static ?string $locale = null;

    /**
     * Notification sender class to use
     *
     * @var class-string<\Crustum\Notification\NotificationSender>|null
     */
    protected static ?string $senderClass = null;

    /**
     * Cached notification sender instance
     *
     * @var \Crustum\Notification\NotificationSender|null
     */
    protected static ?NotificationSender $sender = null;

    /**
     * Locale used when the cached sender was created
     *
     * @var string|null
     */
    protected static ?string $senderLocale = null;

    /**
     * Returns the Channel Registry instance used for creating and using channel instances
     *
     * @return \Crustum\Notification\Registry\ChannelRegistry
     */
    public static function getRegistry(): ChannelRegistry
    {
        if (!isset(static::$registry)) {
            static::$registry = new ChannelRegistry();
            static::$registry->dispatchDiscoveryEvent();
        }

        return static::$registry;
    }

    /**
     * Sets the Channel Registry instance used for creating and using channel instances
     *
     * Also allows for injecting of a new registry instance.
     *
     * @param \Crustum\Notification\Registry\ChannelRegistry $registry Injectable registry object
     * @return void
     */
    public static function setRegistry(ChannelRegistry $registry): void
    {
        static::$registry = $registry;
        $registry->dispatchDiscoveryEvent();
    }

    /**
     * Get a ChannelInterface object for the named notification channel
     *
     * Can be called with channel name, class name, or enum:
     * - NotificationManager::channel('database')
     * - NotificationManager::channel(DatabaseChannel::class)
     * - NotificationManager::channel(SomeChannelEnum::Database)
     *
     * @param \UnitEnum|string $name The name, class name, or enum of the notification channel
     * @return \Crustum\Notification\Channel\ChannelInterface
     * @throws \InvalidArgumentException When channel configuration is missing
     */
    public static function channel(UnitEnum|string $name): ChannelInterface
    {
        $name = static::resolveChannelName($name);
        $registry = static::getRegistry();

        if (class_exists($name) && is_subclass_of($name, ChannelInterface::class)) {
            $className = $name;
            $name = static::_getChannelNameFromClass($className);

            if (!$registry->has($name)) {
                $registry->load($name, ['className' => $className]);
            }

            return $registry->get($name);
        }

        if ($registry->has($name)) {
            return $registry->get($name);
        }

        static::buildChannel($name);

        return $registry->get($name);
    }

    /**
     * Build and load a notification channel
     *
     * @param string $name Name of the channel configuration
     * @return void
     * @throws \InvalidArgumentException When channel configuration is missing
     */
    protected static function buildChannel(string $name): void
    {
        $registry = static::getRegistry();

        $defaultChannels = static::_getDefaultChannels();
        if (isset($defaultChannels[$name])) {
            $config = ['className' => $defaultChannels[$name]];
            $registry->load($name, $config);

            return;
        }

        if (empty(static::$config[$name]['className'])) {
            throw new InvalidArgumentException(
                sprintf('The `%s` notification channel configuration does not exist.', $name),
            );
        }

        $config = static::$config[$name];
        $registry->load($name, $config);
    }

    /**
     * Get default channel mappings
     *
     * @return array<string, class-string<\Crustum\Notification\Channel\ChannelInterface>>
     */
    protected static function _getDefaultChannels(): array
    {
        return [
            'database' => DatabaseChannel::class,
            'mail' => MailChannel::class,
        ];
    }

    /**
     * Resolve a channel name from a string or enum
     *
     * @param \UnitEnum|string $name Channel name or enum
     * @return string Channel name
     */
    protected static function resolveChannelName(UnitEnum|string $name): string
    {
        if ($name instanceof BackedEnum) {
            return (string)$name->value;
        }

        if ($name instanceof UnitEnum) {
            return $name->name;
        }

        return $name;
    }

    /**
     * Get channel name from class name
     *
     * @param string $className Channel class name
     * @return string Channel name
     */
    protected static function _getChannelNameFromClass(string $className): string
    {
        $parts = explode('\\', $className);
        $shortName = end($parts);

        return strtolower(str_replace('Channel', '', $shortName));
    }

    /**
     * Configure the sender class to use
     *
     * @param class-string<\Crustum\Notification\NotificationSender> $class Sender class name
     * @return void
     */
    public static function configureSender(string $class): void
    {
        static::$senderClass = $class;
        static::clearSenderCache();
    }

    /**
     * Reset the sender class to default
     *
     * @return void
     */
    public static function resetSender(): void
    {
        static::$senderClass = null;
        static::$locale = null;
        static::clearSenderCache();
    }

    /**
     * Clear the cached sender instance
     *
     * @return void
     */
    protected static function clearSenderCache(): void
    {
        static::$sender = null;
        static::$senderLocale = null;
    }

    /**
     * Get a sender instance
     *
     * Reuses a single sender instance while the class and locale stay unchanged,
     * including the cached sender's current locale.
     *
     * @param string|null $locale Locale for notifications
     * @return \Crustum\Notification\NotificationSender
     */
    public static function getSender(?string $locale = null): NotificationSender
    {
        $class = static::$senderClass ?? NotificationSender::class;

        if (
            !static::$sender instanceof NotificationSender
            || !(static::$sender instanceof $class)
            || static::$senderLocale !== $locale
            || static::$sender->getLocale() !== static::$senderLocale
        ) {
            static::$sender = new $class($locale);
            static::$senderLocale = $locale;
        }

        return static::$sender;
    }

    /**
     * Send the given notification to the given notifiable entities
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable|iterable<\Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable> $notifiables The entity or entities to notify
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @return void
     */
    public static function send(EntityInterface|AnonymousNotifiable|iterable $notifiables, Notification $notification): void
    {
        $sender = static::getSender(static::$locale);
        static::$locale = null;
        $sender->send($notifiables, $notification);
    }

    /**
     * Send the given notification immediately
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable|iterable<\Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable> $notifiables The entity or entities to notify
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @param array<string>|null $channels Optional array of specific channels to use
     * @return void
     */
    public static function sendNow(EntityInterface|AnonymousNotifiable|iterable $notifiables, Notification $notification, ?array $channels = null): void
    {
        $sender = static::getSender(static::$locale);
        static::$locale = null;
        $sender->sendNow($notifiables, $notification, $channels);
    }

    /**
     * Set the locale for notifications
     *
     * The pending locale is consumed by the next static send, and the
     * returned sender can also be chained directly:
     * `NotificationManager::locale('es')->send($users, $notification)`.
     *
     * @param string $locale Locale code
     * @return \Crustum\Notification\NotificationSender Sender carrying the selected locale
     */
    public static function locale(string $locale): NotificationSender
    {
        static::$locale = $locale;
        static::clearSenderCache();

        return static::getSender($locale);
    }

    /**
     * Get the list of configured channels
     *
     * Includes the bundled default channels, which always resolve even
     * without an explicit configuration entry.
     *
     * @return list<string> List of channel names
     */
    public static function configured(): array
    {
        return array_values(array_unique([
            ...array_map(strval(...), array_keys(static::$config)),
            ...array_keys(static::_getDefaultChannels()),
        ]));
    }

    /**
     * Create an AnonymousNotifiable with routing for a single channel
     *
     * ```
     * NotificationManager::route('broadcast', 'admin-channel')
     *     ->notify(new SystemAlert('Server down'));
     * ```
     *
     * @param string $channel Channel name
     * @param mixed $route Routing information
     * @return \Crustum\Notification\AnonymousNotifiable
     */
    public static function route(string $channel, mixed $route): AnonymousNotifiable
    {
        return new AnonymousNotifiable()->route($channel, $route);
    }

    /**
     * Create an AnonymousNotifiable with routing for multiple channels
     *
     * ```
     * NotificationManager::routes([
     *     'broadcast' => 'admin-channel',
     *     'slack' => '#alerts',
     * ])->notify(new SystemAlert('Server down'));
     * ```
     *
     * @param array<string, mixed> $routes Channel routing information
     * @return \Crustum\Notification\AnonymousNotifiable
     */
    public static function routes(array $routes): AnonymousNotifiable
    {
        $anonymous = new AnonymousNotifiable();

        foreach ($routes as $channel => $route) {
            $anonymous->route($channel, $route);
        }

        return $anonymous;
    }
}
