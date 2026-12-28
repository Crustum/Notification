<?php
declare(strict_types=1);

namespace Crustum\Notification\Extension;

use Crustum\Notification\Registry\ChannelRegistry;

/**
 * Channel Provider Interface
 *
 * Defines the contract for channel plugins to register themselves with the core
 * notification system through the `Notification.Registry.discover` event.
 * Channel providers enable a decentralized plugin ecosystem where each
 * notification channel can be developed, distributed, and maintained
 * independently.
 *
 * Example Usage:
 * ```
 * class TelegramChannelProvider implements ChannelProviderInterface
 * {
 *     public function provides(): array
 *     {
 *         return ['telegram'];
 *     }
 *
 *     public function register(ChannelRegistry $registry): void
 *     {
 *         $config = array_merge(
 *             $this->getDefaultConfig(),
 *             (array)Configure::read('Notification.channels.telegram', []),
 *         );
 *
 *         $registry->load('telegram', [
 *             'className' => TelegramChannel::class,
 *         ] + $config);
 *     }
 *
 *     public function getDefaultConfig(): array
 *     {
 *         return [
 *             'token' => env('TELEGRAM_BOT_TOKEN'),
 *             'timeout' => 30,
 *         ];
 *     }
 * }
 * ```
 */
interface ChannelProviderInterface
{
    /**
     * Get channel names provided by this provider
     *
     * This is descriptive metadata about the channels the provider
     * registers. Core discovery does not call it; providers may use it
     * for their own tooling and diagnostics.
     *
     * @return array<string> List of channel names (e.g., ['telegram', 'slack'])
     */
    public function provides(): array;

    /**
     * Register channels with the registry
     *
     * Called by the provider's discovery-event listener with the channel
     * registry being built. Registration typically merges the provider's
     * default configuration with application
     * `Notification.channels.<name>` configuration and loads the channel
     * through the registry.
     *
     * @param \Crustum\Notification\Registry\ChannelRegistry $registry The channel registry
     * @return void
     */
    public function register(ChannelRegistry $registry): void;

    /**
     * Get default configuration for the channel
     *
     * Called by the provider's own `register()` implementation to merge
     * service defaults (API keys, timeouts, and other service-specific
     * settings) under application configuration. Core does not call it
     * directly.
     *
     * @return array<string, mixed> Default configuration array
     */
    public function getDefaultConfig(): array;
}
