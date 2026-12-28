<?php
declare(strict_types=1);

namespace Crustum\Notification\TestSuite\Constraint\Notification;

/**
 * NotificationSent
 *
 * Asserts that a notification of a specific class was sent
 *
 * @internal
 */
class NotificationSent extends NotificationConstraintBase
{
    /**
     * Checks if notification was sent
     *
     * @param mixed $other Notification class name
     * @return bool
     */
    protected function matches(mixed $other): bool
    {
        $notificationClass = $other;
        $notifications = $this->getNotifications();

        foreach ($notifications as $notification) {
            if ($notification['notification_class'] === $notificationClass) {
                return true;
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
        if ($this->at !== null) {
            return sprintf('notification #%d was sent', $this->at);
        }

        return 'notification was sent';
    }

    /**
     * Failure description naming the expected class and actual captures.
     *
     * @param mixed $other Notification class name
     * @return string
     */
    protected function failureDescription(mixed $other): string
    {
        $actual = $this->actualClassCount((string)$other);

        return sprintf('notification %s was sent (actual: %d captured)', $other, $actual);
    }
}
