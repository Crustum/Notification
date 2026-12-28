<?php
declare(strict_types=1);

namespace Crustum\Notification\TestSuite\Constraint\Notification;

/**
 * NoNotificationSent
 *
 * Asserts that no notifications were sent
 *
 * @internal
 */
class NoNotificationSent extends NotificationConstraintBase
{
    /**
     * Checks if no notifications were sent
     *
     * @param mixed $other Not used
     * @return bool
     */
    protected function matches(mixed $other): bool
    {
        $notifications = $this->getNotifications();

        return $notifications === [];
    }

    /**
     * Assertion message
     *
     * @return string
     */
    public function toString(): string
    {
        $notifications = $this->getNotifications();

        if ($notifications !== []) {
            $classes = array_unique(array_column($notifications, 'notification_class'));

            return sprintf(
                'no notifications were sent (but found: %s)',
                implode(', ', $classes),
            );
        }

        return 'no notifications were sent';
    }

    /**
     * Failure description with the actual captured total and classes.
     *
     * @param mixed $other Not used
     * @return string
     */
    protected function failureDescription(mixed $other): string
    {
        return sprintf(
            'no notifications were sent (actual: %d captured: %s)',
            count($this->getNotifications()),
            $this->capturedClassList(),
        );
    }
}
