<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\UseCases;

use Contexis\Events\Booking\Application\Contracts\BookingAction;
use Contexis\Events\Booking\Application\DTOs\BookingActionRequest;
use Contexis\Events\Booking\Application\Services\CancelOpenBookingTransactions;
use Contexis\Events\Communication\Application\BookingEmailWarnings;
use Contexis\Events\Communication\Application\Contracts\BookingEmailTrigger;
use Contexis\Events\Communication\Application\DTOs\BookingEmailResult;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\Enums\BookingLogEvent;
use Contexis\Events\Booking\Domain\Enums\BookingLogLevel;
use Contexis\Events\Booking\Domain\ValueObjects\LogEntry;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\Contracts\CurrentActorProvider;

final class CancelBooking implements BookingAction
{
    public function __construct(
        private BookingRepository $repository,
        private Clock $clock,
        private CurrentActorProvider $currentActorProvider,
        private BookingEmailTrigger $bookingEmailTrigger,
        private ?CancelOpenBookingTransactions $openTransactionCanceler = null,
        private ?\Contexis\Events\Booking\Application\Contracts\BookingCapacityLock $capacityLock = null,
    ) {
    }

    public function execute(BookingActionRequest $request): BookingEmailResult
    {
        $booking = $this->repository->findByReference($request->reference);
        if ($booking === null || $this->capacityLock === null) {
            return $this->apply($request);
        }

        return $this->capacityLock->run($booking->eventId, fn () => $this->apply($request));
    }

    private function apply(BookingActionRequest $request): BookingEmailResult
    {
        $booking = $this->repository->findByReference($request->reference);

        if ($booking === null) {
            throw new \DomainException("Booking not found: {$request->reference}");
        }

        if (!$booking->status->canTransitionTo(BookingStatus::CANCELED)) {
            throw new \DomainException(
                "Cannot transition from {$booking->status->name} to " . BookingStatus::CANCELED->name
            );
        }

        $id = $booking->id ?? throw new \RuntimeException('Booking has no ID');
        $updatedBooking = $booking
            ->withBookingStatus(BookingStatus::CANCELED)
            ->appendLogEntry(new LogEntry(
                eventType: BookingLogEvent::Cancelled,
                level: BookingLogLevel::Error,
                actor: $this->currentActorProvider->current(),
                timestamp: $this->clock->now(),
                cancellationReason: $request->cancellationReason,
            ));

        $this->repository->updateStatus($id, BookingStatus::CANCELED, $updatedBooking->logEntries);
        $this->openTransactionCanceler?->execute($booking);

        if (!$request->sendMail) {
            return BookingEmailResult::empty();
        }

        $emailResult = $this->bookingEmailTrigger->trigger(
            EmailTrigger::BOOKING_CANCELLED,
            $id,
            $request->cancellationReason,
        );
        $logEntries = BookingEmailWarnings::appendToLogEntries(
            $updatedBooking->logEntries,
            $emailResult,
            $this->clock->now(),
        );

        if ($logEntries !== $updatedBooking->logEntries) {
            $this->repository->updateStatus($id, BookingStatus::CANCELED, $logEntries);
        }

        return $emailResult;
    }
}
