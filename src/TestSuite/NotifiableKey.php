<?php
declare(strict_types=1);

namespace Crustum\Notification\TestSuite;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorInterface;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Model\Table\NotificationsTable;

/**
 * Notifiable Key
 *
 * Derives the identity key used by the test sender and its assertion
 * constraints to match captured notifications against notifiables.
 * Composite primary keys are encoded in full, never truncated to their
 * first component.
 *
 * @internal
 */
final class NotifiableKey
{
    /**
     * Resolve the identity key for a notifiable or compared entity.
     *
     * @param object $notifiable The notifiable or entity to identify
     * @param \Cake\ORM\Locator\LocatorInterface $locator Table locator
     * @return string Unique identifier string
     */
    public static function resolve(object $notifiable, LocatorInterface $locator): string
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return 'anonymous_' . spl_object_id($notifiable);
        }

        if ($notifiable instanceof EntityInterface) {
            $source = $notifiable->getSource();
            if ($source !== '' && $source !== '0') {
                $table = $locator->get($source);
                $values = [];
                foreach ((array)$table->getPrimaryKey() as $field) {
                    $values[] = $notifiable->get($field);
                }

                return NotificationsTable::encodeForeignKey($values);
            }
        }

        return (string)spl_object_id($notifiable);
    }
}
