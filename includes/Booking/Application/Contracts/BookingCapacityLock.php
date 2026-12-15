<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\Contracts;

use Contexis\Events\Event\Domain\ValueObjects\EventId;

interface BookingCapacityLock
{
    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function run(EventId $eventId, callable $operation): mixed;
}
