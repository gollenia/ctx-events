<?php

declare(strict_types=1);

namespace Contexis\Events\Payment\Domain;

interface ReservesBookingCapacity
{
    public function reservationMinutes(): int;

    public function initiateReservedPayment(
        \Contexis\Events\Booking\Domain\Booking $booking,
        \Contexis\Events\Shared\Domain\ValueObjects\Price $amount,
        int $attempt,
    ): Transaction;
}
