<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\UseCases;

use Contexis\Events\Booking\Application\DTOs\CancelBookingAttendeeRequest;
use Contexis\Events\Booking\Application\Services\SynchronizeBookingPaymentBalance;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\Enums\BookingLogEvent;
use Contexis\Events\Booking\Domain\Enums\BookingLogLevel;
use Contexis\Events\Booking\Domain\Services\CalculateBookingPrice;
use Contexis\Events\Booking\Domain\ValueObjects\AttendeeId;
use Contexis\Events\Booking\Domain\ValueObjects\BookingNotesCollection;
use Contexis\Events\Booking\Domain\ValueObjects\LogEntry;
use Contexis\Events\Communication\Application\BookingEmailWarnings;
use Contexis\Events\Communication\Application\Contracts\BookingEmailTrigger;
use Contexis\Events\Communication\Application\DTOs\BookingEmailResult;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;
use Contexis\Events\Event\Domain\EventRepository;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\Contracts\CurrentActorProvider;
use Contexis\Events\Shared\Domain\ValueObjects\Price;

final class CancelBookingAttendee
{
    public function __construct(
        private BookingRepository $bookingRepository,
        private EventRepository $eventRepository,
        private CalculateBookingPrice $calculateBookingPrice,
        private Clock $clock,
        private CurrentActorProvider $currentActorProvider,
        private BookingEmailTrigger $bookingEmailTrigger,
        private ?SynchronizeBookingPaymentBalance $paymentBalanceSynchronizer = null,
        private ?\Contexis\Events\Booking\Application\Contracts\BookingCapacityLock $capacityLock = null,
    ) {
    }

    public function execute(CancelBookingAttendeeRequest $request): BookingEmailResult
    {
        $booking = $this->bookingRepository->findByReference($request->reference);
        $cancel = fn (): BookingEmailResult => $this->cancel($request);
        return $booking === null || $this->capacityLock === null
            ? $cancel()
            : $this->capacityLock->run($booking->eventId, $cancel);
    }

    private function cancel(CancelBookingAttendeeRequest $request): BookingEmailResult
    {
        $booking = $this->bookingRepository->findByReference($request->reference);

        if ($booking === null) {
            throw new \DomainException('Booking not found.');
        }

        $booking->ensureAttendeesCanBeChanged();

        $attendeeId = AttendeeId::from($request->attendeeId);
        if ($attendeeId === null) {
            throw new \DomainException('Invalid attendee.');
        }

        $attendee = $booking->attendees->getById($attendeeId);
        if ($attendee === null) {
            throw new \DomainException('Attendee not found.');
        }
        if (!$attendee->isActive()) {
            throw new \DomainException('Attendee is already cancelled.');
        }
        if ($booking->countAttendees() <= 1) {
            throw new \DomainException('The last active attendee cannot be cancelled. Cancel the booking instead.');
        }

        $event = $this->eventRepository->find($booking->eventId);
        if ($event === null || $event->tickets === null) {
            throw new \DomainException('Event not found.');
        }

        $cancelledAttendee = $attendee->cancel(
            Price::from($request->cancellationAmountCents, $attendee->ticketPrice->currency),
        );
        $attendees = $booking->attendees->replaceById($attendeeId, $cancelledAttendee);
        $priceSummary = $this->calculateBookingPrice->perform(
            availableTickets: $event->tickets,
            coupon: $booking->coupon,
            attendees: $attendees,
            donation: $booking->priceSummary->donationAmount,
            currency: $booking->priceSummary->finalPrice->currency,
        );

        $updatedBooking = $booking
            ->update(
                $booking->registration,
                $attendees,
                $booking->gateway ?? '',
                $booking->notes ?? BookingNotesCollection::empty(),
                $priceSummary,
            )
            ->appendLogEntry(new LogEntry(
                eventType: BookingLogEvent::AttendeeCancelled,
                level: BookingLogLevel::Error,
                actor: $this->currentActorProvider->current(),
                timestamp: $this->clock->now(),
                message: sprintf(
                    'Attendee %d cancelled',
                    $request->attendeeId
                ),
                cancellationReason: $request->cancellationReason,
            ));

        $this->bookingRepository->update($updatedBooking);

        $bookingId = $updatedBooking->id;
        if ($bookingId === null || !$request->sendMail) {
            $this->paymentBalanceSynchronizer?->execute($booking, $updatedBooking);
            return BookingEmailResult::empty();
        }

        $emailResult = $this->bookingEmailTrigger->trigger(
            EmailTrigger::TICKET_CANCELLED,
            $bookingId,
            $request->cancellationReason,
            cancellationFee: $cancelledAttendee->ticketPrice,
        );
        $logEntries = BookingEmailWarnings::appendToLogEntries(
            $updatedBooking->logEntries,
            $emailResult,
            $this->clock->now(),
        );

        if ($logEntries !== $updatedBooking->logEntries) {
            $this->bookingRepository->update($updatedBooking->withLogEntries($logEntries));
        }

        $this->paymentBalanceSynchronizer?->execute($booking, $updatedBooking);

        return $emailResult;
    }
}
