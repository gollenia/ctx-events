<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\Contracts;

use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;

interface BookingWriter
{
    public function save(Booking $booking): BookingId;
}
