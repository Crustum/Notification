<?php
declare(strict_types=1);

namespace Crustum\Notification\Job\Dto;

use InvalidArgumentException;
use Stringable;

/**
 * Notifiable identity carried in a queued notification envelope.
 *
 * Entity notifiables are identified by model, entity class, full
 * primary key values in key order, connection and loaded relations.
 * Anonymous notifiables carry their channel routes instead.
 */
final class NotifiableData
{
    public const string KIND_ENTITY = 'entity';

    public const string KIND_ANONYMOUS = 'anonymous';

    /**
     * @param string $kind Identity kind, one of the KIND_* constants
     * @param string|null $model Owning model source for entity identities
     * @param string|null $entityClass Entity class for entity identities
     * @param array<int, mixed> $foreignKey Primary key component values in key order
     * @param string|null $connection Connection name for entity identities
     * @param array<int, string> $relations Loaded association names for entity identities
     * @param array<string, mixed> $anonymousRoutes Channel routes for anonymous identities
     */
    public function __construct(
        public string $kind,
        public ?string $model = null,
        public ?string $entityClass = null,
        public array $foreignKey = [],
        public ?string $connection = null,
        public array $relations = [],
        public array $anonymousRoutes = [],
    ) {
        if ($kind !== self::KIND_ENTITY && $kind !== self::KIND_ANONYMOUS) {
            throw new InvalidArgumentException(sprintf('Unknown notifiable identity kind `%s`.', $kind));
        }

        if ($kind === self::KIND_ENTITY) {
            if ($model === null || $model === '') {
                throw new InvalidArgumentException('Entity notifiable identity requires a model.');
            }
            if ($foreignKey === []) {
                throw new InvalidArgumentException('Entity notifiable identity requires primary key values.');
            }
            foreach ($foreignKey as $component) {
                if ($component === null || $component === '' || (!is_scalar($component) && !$component instanceof Stringable)) {
                    throw new InvalidArgumentException('Entity primary key components must be non-empty scalars.');
                }
            }
        }

        foreach ($anonymousRoutes as $route) {
            self::assertJsonSafe($route);
        }
    }

    /**
     * Normalize a primary key component to a transport-safe scalar.
     *
     * @param mixed $value Primary key component value
     * @return string|float|int|bool
     * @throws \InvalidArgumentException When the value cannot travel in the queue payload
     */
    public static function normalizeKeyComponent(mixed $value): bool|float|int|string
    {
        if (is_bool($value) || is_int($value) || is_float($value) || is_string($value)) {
            return $value;
        }
        if ($value instanceof Stringable) {
            return (string)$value;
        }

        throw new InvalidArgumentException('Primary key components must be scalars or stringable values.');
    }

    /**
     * Assert a value is composed of JSON-safe scalars and arrays only.
     *
     * @param mixed $value Value to check
     * @throws \InvalidArgumentException When the value contains non-transportable data
     */
    public static function assertJsonSafe(mixed $value): void
    {
        if ($value === null || is_bool($value) || is_int($value) || is_float($value) || is_string($value)) {
            return;
        }
        if (is_array($value)) {
            foreach ($value as $nested) {
                self::assertJsonSafe($nested);
            }

            return;
        }

        throw new InvalidArgumentException('Queue payload data must contain only scalars and arrays.');
    }
}
