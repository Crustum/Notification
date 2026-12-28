<?php
declare(strict_types=1);

namespace Crustum\Notification;

use Cake\Datasource\EntityInterface;
use Crustum\Notification\Trait\SerializesNotificationTrait;
use RuntimeException;

/**
 * Notification Base Class
 *
 * Abstract base class for all notification types.
 * Concrete notification classes must extend this and implement the via() method.
 *
 * Uses SerializesNotification trait for automatic queue serialization.
 *
 * Usage:
 * ```
 * class WelcomeNotification extends Notification
 * {
 *     public function via(EntityInterface|AnonymousNotifiable $notifiable): array
 *     {
 *         return ['database', 'mail'];
 *     }
 *
 *     public function toDatabase(EntityInterface|AnonymousNotifiable $notifiable): array
 *     {
 *         return ['message' => 'Welcome!'];
 *     }
 * }
 * ```
 */
abstract class Notification
{
    use SerializesNotificationTrait;

    /**
     * Unique notification identifier
     *
     * @var string|null
     */
    protected ?string $id = null;

    /**
     * Locale for this notification
     *
     * @var string|null
     */
    protected ?string $locale = null;

    /**
     * Queue name for queued notifications
     *
     * @var string|null
     */
    protected ?string $queue = null;

    /**
     * Queue connection name
     *
     * @var string|null
     */
    protected ?string $connection = null;

    /**
     * Delay in seconds before sending queued notification
     *
     * @var int|null
     */
    protected ?int $delay = null;

    /**
     * Whether the queued job should ACK when the notifiable entity is missing
     *
     * @var bool
     */
    protected bool $deleteWhenMissingModels = false;

    /**
     * Whether the queued job should be marked as failed on timeout
     *
     * @var bool
     */
    protected bool $failOnTimeout = false;

    /**
     * Whether worker crashes should count towards the maximum exceptions
     *
     * Forward-compat hint carried in the queue payload. The Cake queue
     * worker currently ignores it.
     *
     * @var bool
     */
    protected bool $countCrashesAsExceptions = false;

    /**
     * Whether queued dispatch should wait for the transaction commit
     *
     * Defaults to true so jobs are never pushed inside an open
     * transaction; disable per notification with afterCommit(false).
     *
     * @var bool
     */
    protected bool $afterCommit = true;

    /**
     * Get the notification delivery channels
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity to notify
     * @return array<string|\UnitEnum>|string Channel names, enum cases, or a single channel name
     */
    abstract public function via(EntityInterface|AnonymousNotifiable $notifiable): array|string;

    /**
     * Set the notification ID
     *
     * @param string $id Unique identifier
     * @return void
     */
    public function setId(string $id): void
    {
        $this->id = $id;
    }

    /**
     * Get the notification ID
     *
     * @return string|null
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * Set the locale for this notification
     *
     * @param string $locale Locale code
     * @return $this
     */
    public function locale(string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    /**
     * Get the locale for this notification
     *
     * @return string|null
     */
    public function getLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * Set the queue name for queued notifications
     *
     * @param string $queue Queue name
     * @return $this
     */
    public function onQueue(string $queue): static
    {
        $this->queue = $queue;

        return $this;
    }

    /**
     * Get the queue name
     *
     * @return string|null
     */
    public function getQueue(): ?string
    {
        return $this->queue;
    }

    /**
     * Set the queue connection for queued notifications
     *
     * @param string $connection Connection name
     * @return $this
     */
    public function onConnection(string $connection): static
    {
        $this->connection = $connection;

        return $this;
    }

    /**
     * Get the queue connection
     *
     * @return string|null
     */
    public function getConnection(): ?string
    {
        return $this->connection;
    }

    /**
     * Set delay for queued notifications
     *
     * @param int $seconds Delay in seconds
     * @return $this
     */
    public function delay(int $seconds): static
    {
        $this->delay = $seconds;

        return $this;
    }

    /**
     * Get the delay in seconds
     *
     * @return int|null
     */
    public function getDelay(): ?int
    {
        return $this->delay;
    }

    /**
     * Set whether the queued job should ACK when the notifiable entity is missing
     *
     * @param bool $value True to drop the job quietly when the notifiable row is gone
     * @return $this
     */
    public function deleteWhenMissingModels(bool $value = true): static
    {
        $this->deleteWhenMissingModels = $value;

        return $this;
    }

    /**
     * Whether the queued job should ACK when the notifiable entity is missing
     *
     * @return bool
     */
    public function shouldDeleteWhenMissingModels(): bool
    {
        return $this->deleteWhenMissingModels;
    }

    /**
     * Set whether the queued job should be marked as failed on timeout
     *
     * @param bool $value True to fail the job on timeout
     * @return $this
     */
    public function failOnTimeout(bool $value = true): static
    {
        $this->failOnTimeout = $value;

        return $this;
    }

    /**
     * Whether the queued job should be marked as failed on timeout
     *
     * @return bool
     */
    public function shouldFailOnTimeout(): bool
    {
        return $this->failOnTimeout;
    }

    /**
     * Set whether worker crashes should count towards the maximum exceptions
     *
     * Forward-compat hint carried in the queue payload. The Cake queue
     * worker currently ignores it.
     *
     * @param bool $value True to count worker crashes as exceptions
     * @return $this
     */
    public function countCrashesAsExceptions(bool $value = true): static
    {
        $this->countCrashesAsExceptions = $value;

        return $this;
    }

    /**
     * Whether worker crashes should count towards the maximum exceptions
     *
     * @return bool
     */
    public function shouldCountCrashesAsExceptions(): bool
    {
        return $this->countCrashesAsExceptions;
    }

    /**
     * Set whether queued dispatch should wait for the transaction commit
     *
     * @param bool $value True to dispatch queued jobs only after commit
     * @return $this
     */
    public function afterCommit(bool $value = true): static
    {
        $this->afterCommit = $value;

        return $this;
    }

    /**
     * Whether queued dispatch should wait for the transaction commit
     *
     * @return bool
     */
    public function shouldDispatchAfterCommit(): bool
    {
        return $this->afterCommit;
    }

    /**
     * Get the database representation of the notification
     *
     * Override this method to provide notification data for database storage.
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity receiving the notification
     * @return mixed Database message, array, or object exposing toArray() / a public data property
     */
    public function toDatabase(EntityInterface|AnonymousNotifiable $notifiable): mixed
    {
        return $this->toArray($notifiable);
    }

    /**
     * Get the array representation of the notification
     *
     * Override this method to provide generic notification data.
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity receiving the notification
     * @return array<string, mixed> Notification data
     * @throws \RuntimeException When neither toDatabase() nor toArray() is defined by the subclass
     */
    public function toArray(EntityInterface|AnonymousNotifiable $notifiable): array
    {
        throw new RuntimeException('Notification is missing toDatabase / toArray method.');
    }

    /**
     * Determine if notification should be sent
     *
     * Override this method to conditionally send notifications based on
     * notifiable entity or channel.
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity to notify
     * @param string $channel The channel name
     * @return bool True to send, false to skip
     */
    public function shouldSend(EntityInterface|AnonymousNotifiable $notifiable, string $channel): bool
    {
        return true;
    }

    /**
     * Get the mail representation of the notification
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity receiving the notification
     * @return \Crustum\Notification\Message\MailMessage|string|null
     */
    public function toMail(EntityInterface|AnonymousNotifiable $notifiable): mixed
    {
        return null;
    }
}
