<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Extension;

use Cake\Event\Event;
use Cake\Event\EventManager;
use Cake\TestSuite\TestCase;
use Crustum\Notification\Extension\ChannelProviderInterface;
use Crustum\Notification\Registry\ChannelRegistry;

/**
 * ChannelProviderInterface Test
 *
 * Tests the channel provider interface implementation
 */
class ChannelProviderInterfaceTest extends TestCase
{
    /**
     * Test that mock provider implements interface correctly
     *
     * @return void
     */
    public function testProviderImplementsInterface(): void
    {
        $provider = new MockChannelProvider();

        $this->assertInstanceOf(ChannelProviderInterface::class, $provider);
        $this->assertArrayHasKey(0, $provider->provides());
        $this->assertArrayHasKey('timeout', $provider->getDefaultConfig());
    }

    /**
     * Test provider provides method
     *
     * @return void
     */
    public function testProviderProvidesChannelNames(): void
    {
        $provider = new MockChannelProvider();

        $channels = $provider->provides();

        $this->assertContains('mock', $channels);
    }

    /**
     * Test provider default config
     *
     * @return void
     */
    public function testProviderReturnsDefaultConfig(): void
    {
        $provider = new MockChannelProvider();

        $config = $provider->getDefaultConfig();

        $this->assertArrayHasKey('timeout', $config);
    }

    /**
     * Test provider registration
     *
     * @return void
     */
    public function testProviderRegistersChannel(): void
    {
        $registry = new ChannelRegistry();
        $provider = new MockChannelProvider();

        $provider->register($registry);

        $this->assertTrue($registry->has('mock'));
        $this->assertInstanceOf(MockChannel::class, $registry->get('mock'));
    }

    /**
     * Test provider registration through the discovery event
     *
     * @return void
     */
    public function testProviderRegistersThroughDiscoveryEvent(): void
    {
        $provider = new MockChannelProvider();
        EventManager::instance()->on(
            'Notification.Registry.discover',
            function (Event $event) use ($provider): void {
                /** @var \Crustum\Notification\Registry\ChannelRegistry $registry */
                $registry = $event->getSubject();
                $provider->register($registry);
            },
        );

        try {
            $registry = new ChannelRegistry();
            $registry->dispatchDiscoveryEvent();
        } finally {
            EventManager::instance()->off('Notification.Registry.discover');
        }

        $this->assertTrue($registry->has('mock'));
    }
}
