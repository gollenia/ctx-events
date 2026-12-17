<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\DTOs;

use Contexis\Events\Booking\Domain\ValueObjects\BookingId;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;

final readonly class BookingReminder
{
    public function __construct(public BookingId $bookingId, public EmailTrigger $trigger)
    {
    }
}
