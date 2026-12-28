<?php
declare(strict_types=1);

namespace Crustum\Notification\Job\Dto;

use Crustum\Notification\Notification;
use InvalidArgumentException;

/**
 * Notification payload carried in a queued notification envelope.
 *
 * The data is the DTO representation of the notification: public
 * properties for DTO-shaped notifications, or the `jsonSerialize()`
 * result for custom-mapping notifications. The sender-stamped id and
 * locale travel alongside and are re-applied after reconstruction.
 */
final class QueuedNotificationPayload
{
    /**
     * @param string $class Notification class name
     * @param array<string, mixed> $data DTO representation of the notification
     * @param string|null $id Sender-stamped notification id
     * @param string|null $locale Sender-stamped notification locale
     */
    public function __construct(
        public string $class,
        public array $data = [],
        public ?string $id = null,
        public ?string $locale = null,
    ) {
        if ($class === '' || !is_subclass_of($class, Notification::class)) {
            throw new InvalidArgumentException(sprintf('Queued notification class `%s` is not a Notification subclass.', $class));
        }

        foreach ($data as $value) {
            NotifiableData::assertJsonSafe($value);
        }
    }
}
