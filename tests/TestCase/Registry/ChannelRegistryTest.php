<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Registry;

use Cake\Event\Event;
use Cake\Event\EventManager;
use Cake\TestSuite\TestCase;
use Crustum\Notification\Channel\DatabaseChannel;
use Crustum\Notification\Registry\ChannelRegistry;

/**
 * ChannelRegistry Test
 *
 * Tests the channel registry discovery event functionality
 */
class ChannelRegistryTest extends TestCase
{
    /**
     * Test discovery event is dispatched
     *
     * @return void
     */
    public function testDiscoveryEventIsDispatched(): void
    {
        $eventDispatched = false;
        $capturedRegistry = null;

        EventManager::instance()->on(
            'Notification.Registry.discover',
            function (Event $event) use (&$eventDispatched, &$capturedRegistry): void {
                $eventDispatched = true;
                $capturedRegistry = $event->getSubject();
            },
        );

        $registry = new ChannelRegistry();
        $registry->dispatchDiscoveryEvent();

        $this->assertTrue($eventDispatched, 'Discovery event should be dispatched');
        $this->assertInstanceOf(ChannelRegistry::class, $capturedRegistry);
        $this->assertSame($registry, $capturedRegistry);

        EventManager::instance()->off('Notification.Registry.discover');
    }

    /**
     * Test channels can be registered via discovery event
     *
     * @return void
     */
    public function testChannelsCanBeRegisteredViaDiscoveryEvent(): void
    {
        EventManager::instance()->on(
            'Notification.Registry.discover',
            function (Event $event): void {
                /** @var \Crustum\Notification\Registry\ChannelRegistry $registry */
                $registry = $event->getSubject();
                $registry->load('test', [
                    'className' => DatabaseChannel::class,
                ]);
            },
        );

        $registry = new ChannelRegistry();
        $registry->dispatchDiscoveryEvent();

        $this->assertTrue($registry->has('test'));

        EventManager::instance()->off('Notification.Registry.discover');
    }

    /**
     * A replacement registry still runs discovery for itself.
     *
     * @return void
     */
    public function testSecondRegistryStillDispatchesDiscovery(): void
    {
        $subjects = [];

        EventManager::instance()->on(
            'Notification.Registry.discover',
            function (Event $event) use (&$subjects): void {
                $subjects[] = $event->getSubject();
            },
        );

        try {
            $first = new ChannelRegistry();
            $first->dispatchDiscoveryEvent();
            $first->dispatchDiscoveryEvent();

            $second = new ChannelRegistry();
            $second->dispatchDiscoveryEvent();
        } finally {
            EventManager::instance()->off('Notification.Registry.discover');
        }

        $this->assertSame([$first, $second], $subjects);
    }
}
