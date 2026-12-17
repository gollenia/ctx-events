<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Infrastructure;

use Contexis\Events\Booking\Application\Contracts\BookingReminderLimit;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;

final class WpBookingReminderLimit implements BookingReminderLimit
{
    // Called while holding the event's capacity lock.
    public function claim(BookingId $id): bool
    {
        $key = 'ctx_events_booking_reminder_' . $id->toInt();
        return get_transient($key) === false && set_transient($key, 1, 5 * MINUTE_IN_SECONDS);
    }
}
