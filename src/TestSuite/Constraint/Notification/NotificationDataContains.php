<?php
declare(strict_types=1);

namespace Crustum\Notification\TestSuite\Constraint\Notification;

use Throwable;

/**
 * NotificationDataContains
 *
 * Asserts that a notification contains specific data
 *
 * @internal
 */
class NotificationDataContains extends NotificationConstraintBase
{
    /**
     * Checks if notification data contains key and value
     *
     * @param mixed $other Array with 'class', 'key', and 'value' keys
     * @return bool
     */
    protected function matches(mixed $other): bool
    {
        $notificationClass = $other['class'];
        $dataKey = $other['key'];
        $expectedValue = $other['value'];

        $notifications = $this->getNotifications();

        foreach ($notifications as $notificationData) {
            if ($notificationData['notification_class'] !== $notificationClass) {
                continue;
            }

            $notification = $notificationData['notification'];

            if (is_object($notification) && is_callable([$notification, 'toArray'])) {
                try {
                    $data = $notification->toArray($notificationData['notifiable']);
                } catch (Throwable) {
                    $data = null;
                }

                if (is_array($data) && isset($data[$dataKey]) && $data[$dataKey] === $expectedValue) {
                    return true;
                }
            }

            if (is_object($notification)) {
                $publicProperties = get_object_vars($notification);
                if (isset($publicProperties[$dataKey]) && $publicProperties[$dataKey] === $expectedValue) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Assertion message
     *
     * @return string
     */
    public function toString(): string
    {
        return 'notification contains expected data';
    }
}
