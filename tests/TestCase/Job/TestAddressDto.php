<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Job;

/**
 * Nested DTO carried by a DTO-shaped notification.
 */
class TestAddressDto
{
    /**
     * @param string $city City
     * @param string $zip Postal code
     */
    public function __construct(
        public string $city,
        public string $zip,
    ) {
    }
}
