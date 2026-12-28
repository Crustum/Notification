<?php
declare(strict_types=1);

namespace Crustum\Notification\TestSuite\Constraint\Notification;

use Cake\ORM\Locator\LocatorAwareTrait;
use Crustum\Notification\TestSuite\NotifiableKey;

/**
 * NotificationSentTo
 *
 * Asserts that a notification was sent to a specific notifiable entity
 *
 * @internal
 * @uses \Cake\ORM\Locator\LocatorAwareTrait
 */
class NotificationSentTo extends NotificationConstraintBase
{
    use LocatorAwareTrait;

    /**
     * Checks if notification was sent to the notifiable
     *
     * @param mixed $other Array with 'notifiable' and 'class' keys, plus optional 'data' map
     * @return bool
     */
    protected function matches(mixed $other): bool
    {
        $notifiable = $other['notifiable'];
        $notificationClass = $other['class'];
        $expectedData = $other['data'] ?? null;
        $truthTest = $other['truthTest'] ?? null;

        $notifiableClass = $notifiable::class;
        $notifiableId = $this->getNotifiableKey($notifiable);

        $notifications = $this->getNotifications();

        foreach ($notifications as $notification) {
            if (
                $notification['notifiable_class'] === $notifiableClass
                && $notification['notifiable_id'] === $notifiableId
                && $notification['notification_class'] === $notificationClass
            ) {
                if ($expectedData === null || $this->notificationDataMatches($notification, $expectedData)) {
                    if ($truthTest === null || $truthTest($notification['notification'], $notifiable)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Get unique key for notifiable
     *
     * @param object $notifiable The notifiable
     * @return string
     */
    protected function getNotifiableKey(object $notifiable): string
    {
        return NotifiableKey::resolve($notifiable, $this->getTableLocator());
    }

    /**
     * Assertion message
     *
     * @return string
     */
    public function toString(): string
    {
        if ($this->at !== null) {
            return sprintf('notification #%d was sent to notifiable', $this->at);
        }

        return 'notification was sent to notifiable';
    }

    /**
     * Failure description naming class, notifiable and actual captures.
     *
     * @param mixed $other Array with 'notifiable' and 'class' keys, plus optional 'data' map
     * @return string
     */
    protected function failureDescription(mixed $other): string
    {
        $notifiable = $other['notifiable'];
        $notifiableClass = $notifiable::class;
        $notifiableId = $this->getNotifiableKey($notifiable);

        $actual = 0;
        foreach ($this->getNotifications() as $notification) {
            if (
                $notification['notifiable_class'] === $notifiableClass
                && $notification['notifiable_id'] === $notifiableId
                && $notification['notification_class'] === $other['class']
            ) {
                $actual++;
            }
        }

        $description = sprintf(
            'notification %s was sent to notifiable %s#%s',
            $other['class'],
            $notifiableClass,
            $notifiableId,
        );
        if (($other['data'] ?? null) !== null) {
            $description .= sprintf(' with data %s', $this->describeValue($other['data']));
        }
        if (($other['truthTest'] ?? null) !== null) {
            $description .= ' passing the truth test';
        }

        return sprintf('%s (actual: %d captured for notifiable)', $description, $actual);
    }
}
