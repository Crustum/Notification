<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Event;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Event\NotificationSendingEvent;
use Crustum\Notification\Notification;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use stdClass;

/**
 * NotificationSendingEvent Test Case
 */
class NotificationSendingEventTest extends TestCase
{
    use VerifiesDoubles;

    /**
     * Test constructor sets event data correctly
     *
     * @return void
     */
    public function testConstructorSetsEventData(): void
    {
        $notifiable = new Entity(['id' => 1]);
        $notification = Double::for(Notification::class);
        $channel = 'database';

        $event = new NotificationSendingEvent($notifiable, $notification, $channel);

        $this->assertEquals(NotificationSendingEvent::NAME, $event->getName());
        $this->assertSame($notifiable, $event->getData('notifiable'));
        $this->assertSame($notification, $event->getData('notification'));
        $this->assertEquals($channel, $event->getData('channel'));
    }

    /**
     * Test getNotifiable returns correct entity
     *
     * @return void
     */
    public function testGetNotifiableReturnsEntity(): void
    {
        $notifiable = new Entity(['id' => 1]);
        $notification = Double::for(Notification::class);
        $channel = 'database';

        $event = new NotificationSendingEvent($notifiable, $notification, $channel);

        $this->assertSame($notifiable, $event->getNotifiable());
        $this->assertInstanceOf(EntityInterface::class, $event->getNotifiable());
    }

    /**
     * Test getNotification returns correct notification
     *
     * @return void
     */
    public function testGetNotificationReturnsNotification(): void
    {
        $notifiable = new Entity(['id' => 1]);
        $notification = Double::for(Notification::class);
        $channel = 'database';

        $event = new NotificationSendingEvent($notifiable, $notification, $channel);

        $this->assertSame($notification, $event->getNotification());
        $this->assertInstanceOf(Notification::class, $event->getNotification());
    }

    /**
     * Test getChannel returns correct channel name
     *
     * @return void
     */
    public function testGetChannelReturnsChannelName(): void
    {
        $notifiable = new Entity(['id' => 1]);
        $notification = Double::for(Notification::class);
        $channel = 'mail';

        $event = new NotificationSendingEvent($notifiable, $notification, $channel);

        $this->assertEquals('mail', $event->getChannel());
    }

    /**
     * Anonymous notifiables are accepted with an explicit subject.
     *
     * @return void
     */
    public function testConstructorAcceptsAnonymousNotifiableAndSubject(): void
    {
        $notifiable = new AnonymousNotifiable();
        $notification = Double::for(Notification::class);
        $subject = new stdClass();

        $event = new NotificationSendingEvent($notifiable, $notification, 'mail', $subject);

        $this->assertSame($notifiable, $event->getNotifiable());
        $this->assertSame($subject, $event->getSubject());
        $this->assertEquals('Model.Notification.sending', $event->getName());
    }

    /**
     * Test event name constant
     *
     * @return void
     */
    public function testEventNameConstant(): void
    {
        $this->assertEquals('Model.Notification.sending', NotificationSendingEvent::NAME);
    }
}
