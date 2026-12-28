<?php
declare(strict_types=1);

namespace Crustum\Notification\Job;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Queue\Dto\DtoManager;
use Cake\Queue\Job\JobInterface;
use Cake\Queue\Job\Message;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\DtoNotificationInterface;
use Crustum\Notification\Job\Dto\NotifiableData;
use Crustum\Notification\Job\Dto\SendQueuedNotificationData;
use Crustum\Notification\Notification;
use Crustum\Notification\NotificationManager;
use Interop\Queue\Processor;
use InvalidArgumentException;
use Throwable;
use TypeError;

/**
 * Send Queued Notification Job
 *
 * Handles sending queued notifications from the queue system.
 * Uses the Cake Queue DTO envelope to store notification data in queue.
 *
 * @uses \Cake\ORM\Locator\LocatorAwareTrait
 */
class SendQueuedNotificationJob implements JobInterface
{
    use LocatorAwareTrait;

    /**
     * Maximum number of attempts before the job is rejected as failed.
     *
     * Read by Cake Queue's limit-attempts consumption extension; the
     * job-level value takes precedence over the worker setting.
     *
     * @var int|null
     */
    public static ?int $maxAttempts = 3;

    /**
     * Whether the job should be marked as failed on timeout
     *
     * @var bool
     */
    public bool $failOnTimeout = false;

    /**
     * Whether worker crashes should count towards the maximum exceptions
     *
     * Forward-compat hint. The Cake queue worker currently ignores it.
     *
     * @var bool
     */
    public bool $countCrashesAsExceptions = false;

    /**
     * Execute the queued notification job
     *
     * @param \Cake\Queue\Job\Message $message Queue message
     * @return string Job execution result (ACK, REJECT, or REQUEUE)
     */
    public function execute(Message $message): string
    {
        try {
            $dto = $message->getDto(SendQueuedNotificationData::class);
        } catch (Throwable $throwable) {
            Log::error('Notification job received an invalid DTO payload: ' . $throwable->getMessage(), [
                'exception' => $throwable,
            ]);

            return Processor::REJECT;
        }

        $this->failOnTimeout = $dto->failOnTimeout;
        $this->countCrashesAsExceptions = $dto->countCrashesAsExceptions;

        try {
            $notification = $this->reconstructNotification($dto);
        } catch (RecordNotFoundException $throwable) {
            if ($dto->deleteWhenMissingModels) {
                return Processor::ACK;
            }

            Log::error('Notification job missing model: ' . $throwable->getMessage(), [
                'exception' => $throwable,
                'notification' => $dto->notification->class,
                'channels' => $dto->channels,
            ]);

            return Processor::REQUEUE;
        } catch (InvalidArgumentException | TypeError $throwable) {
            Log::error('Notification job received an invalid payload: ' . $throwable->getMessage(), [
                'exception' => $throwable,
                'notification' => $dto->notification->class,
                'channels' => $dto->channels,
            ]);

            return Processor::REJECT;
        } catch (Throwable $throwable) {
            Log::error('Notification job failed to restore payload: ' . $throwable->getMessage(), [
                'exception' => $throwable,
                'notification' => $dto->notification->class,
                'channels' => $dto->channels,
            ]);

            return Processor::REQUEUE;
        }

        try {
            $notifiable = $this->restoreNotifiable($dto->notifiable);
        } catch (RecordNotFoundException $throwable) {
            if ($dto->deleteWhenMissingModels) {
                return Processor::ACK;
            }

            Log::error('Notification job missing model: ' . $throwable->getMessage(), [
                'exception' => $throwable,
                'notification' => $dto->notification->class,
                'channels' => $dto->channels,
            ]);

            return Processor::REQUEUE;
        } catch (Throwable $throwable) {
            Log::error('Notification job failed to restore notifiable: ' . $throwable->getMessage(), [
                'exception' => $throwable,
                'notification' => $dto->notification->class,
                'channels' => $dto->channels,
            ]);

            return Processor::REQUEUE;
        }

        try {
            NotificationManager::sendNow($notifiable, $notification, $dto->channels);

            return Processor::ACK;
        } catch (Throwable $throwable) {
            Log::error('Notification job failed: ' . $throwable->getMessage(), [
                'exception' => $throwable,
                'trace' => $throwable->getTraceAsString(),
                'notification' => $dto->notification->class,
                'channels' => $dto->channels,
            ]);

            return Processor::REQUEUE;
        }
    }

    /**
     * Restore the notifiable from its envelope identity.
     *
     * @param \Crustum\Notification\Job\Dto\NotifiableData $data Notifiable identity
     * @return \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When the entity does not exist
     * @throws \InvalidArgumentException When the identity is malformed
     */
    protected function restoreNotifiable(NotifiableData $data): EntityInterface|AnonymousNotifiable
    {
        if ($data->kind === NotifiableData::KIND_ANONYMOUS) {
            $anonymous = new AnonymousNotifiable();
            foreach ($data->anonymousRoutes as $channel => $route) {
                $anonymous->route((string)$channel, $route);
            }

            return $anonymous;
        }

        $options = $data->connection !== null ? ['connection' => $data->connection] : [];
        $table = $this->getTableLocator()->get((string)$data->model, $options);

        $where = [];
        foreach ((array)$table->getPrimaryKey() as $index => $field) {
            $where[$field] = $data->foreignKey[$index] ?? null;
        }

        $query = $table->find()->where($where);
        if ($data->relations !== []) {
            $query->contain($data->relations);
        }

        return $query->firstOrFail();
    }

    /**
     * Reconstruct the notification from its DTO payload.
     *
     * @param \Crustum\Notification\Job\Dto\SendQueuedNotificationData $dto Envelope DTO
     * @return \Crustum\Notification\Notification
     * @throws \InvalidArgumentException When the payload class is not a DTO notification
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When contained models are missing
     * @throws \TypeError When the payload cannot hydrate into the notification class
     */
    protected function reconstructNotification(SendQueuedNotificationData $dto): Notification
    {
        $payload = $dto->notification;
        if (!is_subclass_of($payload->class, Notification::class) || !is_subclass_of($payload->class, DtoNotificationInterface::class)) {
            throw new InvalidArgumentException(sprintf('Queued notification class `%s` is not a DTO notification.', $payload->class));
        }

        $notification = DtoManager::deserialize($payload->data, $payload->class);

        if ($payload->id !== null) {
            $notification->setId($payload->id);
        }
        if ($payload->locale !== null) {
            $notification->locale($payload->locale);
        }

        return $notification;
    }
}
