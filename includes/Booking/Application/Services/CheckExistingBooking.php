<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\Services;

use Contexis\Events\Booking\Application\Contracts\BookingReminderLimit;
use Contexis\Events\Booking\Application\DTOs\ExistingBookingNotice;
use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Booking\Application\DTOs\BookingReminder;
use Contexis\Events\Booking\Domain\Enums\RegistrationMatch;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Shared\Domain\ValueObjects\Email;

final readonly class CheckExistingBooking
{
    public function __construct(
        private BookingRepository $bookings,
        private BookingReminderLimit $limit,
    ) {
    }

    public function check(EventId $eventId, Email $email, AttendeeCollection $requested): BookingReminder|ExistingBookingNotice|null
    {
        $notice = null;
        foreach ($this->bookings->findByEventId($eventId, $email) as $booking) {
            $match = $booking->registrationMatch($email, $requested);
            if ($match === RegistrationMatch::ALL_REQUESTED) {
                return $this->prepareReminder($booking);
            }
            if ($match === RegistrationMatch::PARTIAL) {
                $notice = ExistingBookingNotice::OVERLAP;
            }
        }

        return $notice;
    }

    private function prepareReminder(Booking $booking): BookingReminder|ExistingBookingNotice
    {
        if ($booking->id === null || !$this->limit->claim($booking->id)) {
            return ExistingBookingNotice::CHECK_EMAIL;
        }

        $online = $booking->paymentReservationEndsAt !== null;
        $trigger = match ($booking->status) {
            BookingStatus::APPROVED => $online ? EmailTrigger::BOOKING_CONFIRMED_ONLINE : EmailTrigger::BOOKING_CONFIRMED_MANUAL,
            default => $online ? EmailTrigger::BOOKING_PAYMENT_LINK : EmailTrigger::BOOKING_PENDING_MANUAL,
        };
        return new BookingReminder($booking->id, $trigger);
    }
}
