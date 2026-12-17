<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\Contracts;

use Contexis\Events\Booking\Domain\ValueObjects\BookingId;

interface BookingReminderLimit
{
    public function claim(BookingId $id): bool;
}
