<?php
declare(strict_types=1);

namespace Crustum\Notification\Job\Dto;

use InvalidArgumentException;

/**
 * Envelope DTO for one queued notification delivery.
 *
 * Carried by Cake Queue as a DTO payload (JSON transport); the job
 * hydrates it with `Message::getDto()` and reconstructs the notifiable
 * and notification from it. No PHP serialization is involved.
 */
final class SendQueuedNotificationData
{
    /**
     * @param \Crustum\Notification\Job\Dto\NotifiableData $notifiable Recipient identity
     * @param \Crustum\Notification\Job\Dto\QueuedNotificationPayload $notification Notification payload
     * @param array<int, mixed> $channels Channel names for this job
     * @param bool $failOnTimeout Whether the job should fail on timeout
     * @param bool $countCrashesAsExceptions Whether worker crashes count as exceptions
     * @param bool $deleteWhenMissingModels Whether missing models drop the job silently
     */
    public function __construct(
        public NotifiableData $notifiable,
        public QueuedNotificationPayload $notification,
        public array $channels = [],
        public bool $failOnTimeout = false,
        public bool $countCrashesAsExceptions = false,
        public bool $deleteWhenMissingModels = false,
    ) {
        if ($channels === []) {
            throw new InvalidArgumentException('Queued notification envelope requires at least one channel.');
        }
        foreach ($channels as $channel) {
            if (!is_string($channel) || $channel === '') {
                throw new InvalidArgumentException('Queued notification channels must be non-empty strings.');
            }
        }
    }
}
