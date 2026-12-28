<?php
declare(strict_types=1);

namespace Crustum\Notification;

/**
 * DTO Notification Interface
 *
 * Marker for queued notifications that travel as plain data instead of
 * a PHP-serialized object graph.
 *
 * Two shapes are supported:
 * - DTO-shaped classes with public constructor-promoted properties:
 *   the sender extracts public properties and the worker hydrates the
 *   class through its constructor;
 * - custom mapping classes implementing `JsonSerializable` together
 *   with a static `createFromArray(array $data, bool $nested)` factory,
 *   which is the Cake DTO convention preferred during hydration.
 *
 * Queued notifications must implement this interface; the sender
 * rejects queued notifications that do not.
 */
interface DtoNotificationInterface
{
}
