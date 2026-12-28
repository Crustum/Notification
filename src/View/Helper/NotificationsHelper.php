<?php
declare(strict_types=1);

namespace Crustum\Notification\View\Helper;

use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\View\Helper;
use Crustum\Notification\Model\Entity\Notification;
use Crustum\Notification\Notification as NotificationClass;
use Override;
use Stringable;
use Throwable;

/**
 * Notifications Helper
 *
 * Helper for rendering and formatting notifications in views
 *
 * @uses \Cake\ORM\Locator\LocatorAwareTrait
 */
class NotificationsHelper extends Helper
{
    use LocatorAwareTrait;

    /**
     * Helpers
     *
     * @var array<string>
     */
    #[Override]
    protected array $helpers = ['Html', 'Url', 'Form'];

    /**
     * Default configuration
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected array $defaultConfig = [];

    /**
     * Get notification title
     *
     * Tries in order:
     * 1. Call getTitle() on notification class instance
     * 2. Use 'title' from notification data
     * 3. Convert class name to title case
     *
     * @param \Crustum\Notification\Model\Entity\Notification $notification Notification entity
     * @return string
     */
    public function getNotificationTitle(Notification $notification): string
    {
        $instance = $this->instantiateNotificationType($notification->type);
        if ($instance instanceof NotificationClass && method_exists($instance, 'getTitle')) {
            try {
                return $instance->getTitle();
            } catch (Throwable) {
            }
        }

        if (isset($notification->data['title'])) {
            return $notification->data['title'];
        }

        $parts = explode('\\', $notification->type);
        $className = end($parts);
        $title = preg_replace('/(?<!^)[A-Z]/', ' $0', $className);

        return __($title ?: $className);
    }

    /**
     * Get notification message
     *
     * Tries in order:
     * 1. Use 'message' from notification data
     * 2. Use 'title' from notification data
     * 3. Generic message
     *
     * @param \Crustum\Notification\Model\Entity\Notification $notification Notification entity
     * @return string
     */
    public function getNotificationMessage(Notification $notification): string
    {
        if (isset($notification->data['message'])) {
            return $notification->data['message'];
        }

        return $notification->data['title'] ?? __('You have a new notification');
    }

    /**
     * Get notification types for filtering
     *
     * Returns distinct notification types from database
     *
     * @return array<string, string>
     */
    public function getNotificationTypes(): array
    {
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');

        $types = $notificationsTable->find()
            ->select(['type'])
            ->distinct(['type'])
            ->orderByAsc('type')
            ->all()
            ->extract('type')
            ->toArray();

        $typeMap = [];
        foreach ($types as $type) {
            $parts = explode('\\', (string)$type);
            $className = end($parts);
            $label = preg_replace('/(?<!^)[A-Z]/', ' $0', $className);
            $typeMap[$type] = __($label ?: $className);
        }

        return $typeMap;
    }

    /**
     * Get notification icon class
     *
     * Tries in order:
     * 1. Call getIcon() on notification class instance
     * 2. Use 'icon' from notification data
     * 3. Default to 'bell'
     *
     * @param \Crustum\Notification\Model\Entity\Notification $notification Notification entity
     * @return string
     */
    public function getNotificationIcon(Notification $notification): string
    {
        $instance = $this->instantiateNotificationType($notification->type);
        if ($instance instanceof NotificationClass && method_exists($instance, 'getIcon')) {
            try {
                return $instance->getIcon();
            } catch (Throwable) {
            }
        }

        return $notification->data['icon'] ?? 'bell';
    }

    /**
     * Create a notification instance for display-only method calls.
     *
     * The stored type comes from notification data, so only notification
     * subclasses are created. Classes requiring constructor arguments
     * cannot be instantiated here and yield no instance; callers fall
     * back to stored data and derived labels.
     *
     * @param string $type Notification class name from stored data
     * @return \Crustum\Notification\Notification|null
     */
    protected function instantiateNotificationType(string $type): ?NotificationClass
    {
        if (!is_subclass_of($type, NotificationClass::class)) {
            return null;
        }

        try {
            return new $type();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Format notification data as HTML
     *
     * @param \Crustum\Notification\Model\Entity\Notification $notification Notification entity
     * @return string
     */
    public function formatNotificationData(Notification $notification): string
    {
        if ($notification->data === []) {
            return '';
        }

        $output = '<dl class="notification-data">';
        foreach ($notification->data as $key => $value) {
            if ($key === 'message') {
                continue;
            }

            if ($key === 'title') {
                continue;
            }

            $label = __(ucfirst(str_replace('_', ' ', (string)$key)));
            $output .= sprintf(
                '<dt>%s</dt><dd>%s</dd>',
                h($label),
                $this->formatDataValue($value),
            );
        }

        return $output . '</dl>';
    }

    /**
     * Format a single notification data value for display.
     *
     * Scalars and stringable objects escape as-is; arrays and other
     * objects render as JSON instead of degrading to "Array".
     *
     * @param mixed $value Data value
     * @return string
     */
    protected function formatDataValue(mixed $value): string
    {
        if ($value === null || is_scalar($value) || $value instanceof Stringable) {
            return h((string)($value ?? ''));
        }

        $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return h($encoded === false ? '' : $encoded);
    }
}
