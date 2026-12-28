<?php
declare(strict_types=1);

namespace Crustum\Notification\TestSuite\Constraint\Notification;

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

            if ($this->notificationDataMatches($notificationData, [$dataKey => $expectedValue])) {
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
        return 'notification contains expected data';
    }

    /**
     * Failure description naming class, key, expected value and captures.
     *
     * @param mixed $other Array with 'class', 'key', and 'value' keys
     * @return string
     */
    protected function failureDescription(mixed $other): string
    {
        return sprintf(
            'notification %s contains %s = %s (actual: %d captured of class)',
            $other['class'],
            $other['key'],
            $this->describeValue($other['value'] ?? null),
            $this->actualClassCount((string)$other['class']),
        );
    }
}
