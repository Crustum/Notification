<?php
declare(strict_types=1);

namespace Crustum\Notification\Message;

/**
 * Database Message
 *
 * Represents a notification message that will be stored in the database.
 * This class serves as a data container for database notification payloads.
 *
 * Usage with array:
 * ```
 * return (new DatabaseMessage())
 *     ->data([
 *         'title' => 'New Message',
 *         'message' => 'You have a new message',
 *         'action_url' => '/messages/1',
 *     ]);
 * ```
 *
 * Usage with fluent API:
 * ```
 * return DatabaseMessage::new()
 *     ->title('New Message')
 *     ->message('You have a new message')
 *     ->actionUrl('/messages/1')
 *     ->icon('envelope')
 *     ->type('info');
 * ```
 *
 * @phpstan-consistent-constructor
 */
class DatabaseMessage
{
    use PayloadTrait;

    /**
     * The data that should be stored with the notification
     *
     * @var array<string, mixed>
     */
    protected array $data = [];

    /**
     * Create a new database message instance
     *
     * @param array<string, mixed> $data Initial notification data
     */
    public function __construct(array $data = [])
    {
        $this->data = $this->normalizeData($data);
    }

    /**
     * Create a new database message instance
     *
     * @param array<string, mixed> $data Initial notification data
     * @phpstan-return static
     */
    public static function new(array $data = []): static
    {
        return new static($data);
    }

    /**
     * Set the data for the notification
     *
     * @param array<string, mixed> $data Notification data
     */
    public function data(array $data): static
    {
        $this->data = $this->normalizeData($data);

        return $this;
    }

    /**
     * Serialize Action objects carried in the actions key.
     *
     * @param array<string, mixed> $data Notification data
     * @return array<string, mixed>
     */
    protected function normalizeData(array $data): array
    {
        if (isset($data['actions']) && is_array($data['actions'])) {
            $data['actions'] = array_map(
                static fn(mixed $action): mixed => $action instanceof Action ? $action->toArray() : $action,
                $data['actions'],
            );
        }

        return $data;
    }

    /**
     * Get the notification data
     *
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * Convert message to array
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
