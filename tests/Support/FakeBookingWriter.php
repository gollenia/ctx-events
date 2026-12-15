<?php

declare(strict_types=1);

namespace Tests\Support;

use Contexis\Events\Booking\Application\Contracts\BookingWriter;
use Contexis\Events\Booking\Domain\AttendeeRepository;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;

final readonly class FakeBookingWriter implements BookingWriter
{
    public function __construct(private BookingRepository $bookings, private AttendeeRepository $attendees) {}

    public function save(Booking $booking): BookingId
    {
        $id = $this->bookings->save($booking);
        $this->attendees->saveAll($booking->attendees, $id);
        return $id;
    }
}
