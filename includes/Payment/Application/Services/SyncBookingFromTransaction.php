<?php

declare(strict_types=1);

namespace Contexis\Events\Payment\Application\Services;

use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\Enums\BookingLogEvent;
use Contexis\Events\Booking\Domain\Enums\BookingLogLevel;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Booking\Domain\ValueObjects\LogEntry;
use Contexis\Events\Communication\Application\BookingEmailWarnings;
use Contexis\Events\Communication\Application\Contracts\BookingEmailTrigger;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;
use Contexis\Events\Event\Domain\EventRepository;
use Contexis\Events\Payment\Domain\Enums\TransactionStatus;
use Contexis\Events\Payment\Domain\Transaction;
use Contexis\Events\Payment\Domain\TransactionRepository;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\ValueObjects\Actor;

final class SyncBookingFromTransaction
{
    public function __construct(
        private BookingRepository $bookingRepository,
        private EventRepository $eventRepository,
        private TransactionRepository $transactionRepository,
        private Clock $clock,
        private BookingEmailTrigger $bookingEmailTrigger,
    ) {
    }

    public function execute(Transaction $transaction, Actor $actor): void
    {
        $booking = $this->bookingRepository->find($transaction->bookingId);

        if ($booking === null) {
            throw new \DomainException("Booking not found for transaction: {$transaction->externalId}");
        }

        $targetStatus = $this->targetStatus($transaction, $booking->status, $booking->priceSummary->finalPrice->amountCents);

        if ($targetStatus === BookingStatus::EXPIRED && ($booking->paymentAttemptInProgress !== null
            || ($booking->paymentReservationEndsAt !== null && $booking->paymentReservationEndsAt > $this->clock->now()))) {
            return;
        }

        if ($targetStatus === null || $booking->status === $targetStatus) {
            return;
        }

        if (!$booking->status->canTransitionTo($targetStatus)) {
            return;
        }

        $event = $this->eventRepository->find($booking->eventId);
        $eventIsPast = $event !== null && $event->isPast($this->clock->now());
        if ($eventIsPast && $targetStatus === BookingStatus::APPROVED) {
            return;
        }

        $trigger = match (true) {
            $eventIsPast => null,
            $targetStatus === BookingStatus::APPROVED => EmailTrigger::BOOKING_CONFIRMED_ONLINE,
            $transaction->gateway === 'offline' => EmailTrigger::BOOKING_OFFLINE_EXPIRED,
            default => EmailTrigger::BOOKING_PAYMENT_FAILED,
        };
        $this->changeStatus($booking, $targetStatus, $actor, $trigger);
    }

    public function expireReservation(BookingId $id, Actor $actor): void
    {
        $booking = $this->bookingRepository->find($id);
        if ($booking === null || $booking->status !== BookingStatus::PENDING
            || $booking->paymentReservationEndsAt === null
            || $booking->paymentReservationEndsAt > $this->clock->now()) {
            return;
        }

        if ($booking->paymentAttemptInProgress !== null) {
            return;
        }

        $paidCents = 0;
        foreach ($this->transactionRepository->findByBookingId($id) as $transaction) {
            if ($transaction->status === TransactionStatus::PENDING) {
                return;
            }
            if ($transaction->status === TransactionStatus::PAID) {
                $paidCents += $transaction->amount->amountCents;
            }
        }

        if ($paidCents >= $booking->priceSummary->finalPrice->toInt()) {
            $this->changeStatus($booking, BookingStatus::APPROVED, $actor, EmailTrigger::BOOKING_CONFIRMED_ONLINE);
            return;
        }

        $this->changeStatus($booking, BookingStatus::EXPIRED, $actor, EmailTrigger::BOOKING_PAYMENT_FAILED);
    }

    public function reconcilePreviouslyExpired(Transaction $transaction, Actor $actor): void
    {
        $booking = $this->bookingRepository->find($transaction->bookingId);
        if ($booking === null || $booking->status !== BookingStatus::PENDING) {
            return;
        }

        foreach ($booking->logEntries ?? [] as $entry) {
            if ($entry->eventType === BookingLogEvent::Restored && $entry->timestamp >= $transaction->createdAt) {
                return;
            }
        }

        $this->execute($transaction, $actor);
    }

    private function changeStatus(Booking $booking, BookingStatus $targetStatus, Actor $actor, ?EmailTrigger $trigger): void
    {
        $eventType = $targetStatus === BookingStatus::APPROVED
            ? BookingLogEvent::Approved
            : BookingLogEvent::Updated;

        $updatedBooking = $booking
            ->withBookingStatus($targetStatus)
            ->appendLogEntry(new LogEntry(
                eventType: $eventType,
                level: BookingLogLevel::Info,
                actor: $actor,
                timestamp: $this->clock->now(),
            ));

        $bookingId = $booking->id ?? throw new \RuntimeException('Booking has no ID');
        $this->bookingRepository->updateStatus($bookingId, $targetStatus, $updatedBooking->logEntries);

        if ($trigger === null) {
            return;
        }

        $emailResult = $this->bookingEmailTrigger->trigger($trigger, $bookingId);

        $logEntries = BookingEmailWarnings::appendToLogEntries(
            $updatedBooking->logEntries,
            $emailResult,
            $this->clock->now(),
        );

        if ($logEntries !== $updatedBooking->logEntries) {
            $this->bookingRepository->updateStatus($bookingId, $targetStatus, $logEntries);
        }
    }

    private function targetStatus(Transaction $transaction, BookingStatus $bookingStatus, int $requiredCents): ?BookingStatus
    {
        $transactions = $this->transactionRepository->findByBookingId($transaction->bookingId)->toArray();
        $paidCents = 0;
        $hasPending = false;
        foreach ($transactions as $candidate) {
            if ($candidate->status === TransactionStatus::PAID) {
                $paidCents += $candidate->amount->amountCents;
            }
            if ($candidate->status === TransactionStatus::PENDING) {
                $hasPending = true;
            }
        }

        if ($paidCents >= $requiredCents) {
            return BookingStatus::APPROVED;
        }

        if ($bookingStatus === BookingStatus::APPROVED || $hasPending) {
            return null;
        }

        return match ($transaction->status) {
            TransactionStatus::EXPIRED,
            TransactionStatus::FAILED,
            TransactionStatus::CANCELED => BookingStatus::EXPIRED,
            default => null,
        };
    }
}
