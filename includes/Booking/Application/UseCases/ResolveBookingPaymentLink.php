<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\UseCases;

use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Application\Contracts\BookingCapacityLock;
use Contexis\Events\Event\Domain\EventRepository;
use Contexis\Events\Event\Application\Service\CheckTicketAvailibility;
use Contexis\Events\Payment\Domain\ReservesBookingCapacity;
use Contexis\Events\Payment\Application\Services\StartReservedPayment;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Payment\Domain\Enums\TransactionStatus;
use Contexis\Events\Payment\Domain\GatewayRepository;
use Contexis\Events\Payment\Domain\PaymentGateway;
use Contexis\Events\Payment\Domain\Transaction;
use Contexis\Events\Payment\Domain\TransactionRepository;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\ValueObjects\Price;

final class ResolveBookingPaymentLink
{
    public function __construct(
        private BookingRepository $bookingRepository,
        private TransactionRepository $transactionRepository,
        private GatewayRepository $gatewayRepository,
        private Clock $clock,
        private ?BookingCapacityLock $capacityLock = null,
        private ?EventRepository $eventRepository = null,
    ) {
    }

    public function execute(string $reference, bool $allowRenewal = false): Transaction
    {
        $booking = $this->bookingRepository->findByReference($reference);
        if ($booking === null) {
            throw new \DomainException("Booking with reference {$reference} not found");
        }

        $resolve = fn (): Transaction => $this->resolve($reference, $allowRenewal);
        return $this->capacityLock === null ? $resolve() : $this->capacityLock->run($booking->eventId, $resolve);
    }

    private function resolve(string $reference, bool $allowRenewal): Transaction
    {
        $booking = $this->bookingRepository->findByReference($reference);

        if ($booking === null) {
            throw new \DomainException("Booking with reference {$reference} not found");
        }

        if ($booking->status === BookingStatus::CANCELED || ($booking->status === BookingStatus::EXPIRED && !$allowRenewal)) {
            throw new \DomainException('This booking must be restored before it can be paid.');
        }

        $bookingId = $booking->id;
        if ($bookingId === null) {
            throw new \RuntimeException('Booking has no ID.');
        }

        if ($booking->priceSummary->isFree()) {
            throw new \DomainException('Free bookings do not require a payment link.');
        }

        $gatewayId = trim((string) $booking->gateway);
        if ($gatewayId === '') {
            throw new \DomainException('Booking has no payment gateway configured.');
        }

        $gateway = $this->gatewayRepository->find($gatewayId);
        if ($gateway === null) {
            throw new \DomainException("Payment gateway not found: {$gatewayId}");
        }

        $outstandingAmount = $this->outstandingAmount($booking, $bookingId);
        if ($outstandingAmount->isFree()) {
            throw new \DomainException('Booking has already been paid.');
        }

        $reusableTransaction = $this->findReusableTransaction($bookingId, $gateway);
        if ($reusableTransaction !== null) {
            if ($booking->status === BookingStatus::EXPIRED
                || ($booking->paymentReservationEndsAt !== null && $booking->paymentReservationEndsAt <= $this->clock->now())) {
                throw new \DomainException('The previous payment is still being processed.');
            }
            return $reusableTransaction;
        }

        $outstandingAmount = $this->outstandingAmount($booking, $bookingId);
        if ($outstandingAmount->isFree()) {
            throw new \DomainException('Booking has already been paid.');
        }

        $deadlinePassed = $booking->paymentReservationEndsAt !== null
            && $booking->paymentReservationEndsAt <= $this->clock->now();
        // The scheduled reconciliation may not have marked this reservation expired yet.
        if ($booking->status === BookingStatus::EXPIRED
            || ($allowRenewal && $deadlinePassed && $booking->status === BookingStatus::PENDING)) {
            if (!$gateway instanceof ReservesBookingCapacity || $booking->paymentReservationEndsAt === null) {
                throw new \DomainException('This booking must be restored before it can be paid.');
            }
            if ($booking->paymentAttemptInProgress !== null) {
                throw new \DomainException('The previous payment is still being processed.');
            }
            $booking = $this->renewReservation($booking, $gateway);
        }

        if ($booking->paymentReservationEndsAt !== null && $booking->paymentReservationEndsAt <= $this->clock->now()) {
            throw new \DomainException('The payment reservation has ended.');
        }

        if ($gateway instanceof ReservesBookingCapacity && $booking->paymentReservationEndsAt !== null) {
            return (new StartReservedPayment($this->bookingRepository, $this->transactionRepository))
                ->execute($booking, $gateway, $outstandingAmount);
        }

        $transaction = $gateway->initiatePayment($booking, $outstandingAmount);
        if ($transaction->checkoutUrl === null) {
            throw new \DomainException('Payment gateway does not provide an online checkout URL.');
        }

        $this->transactionRepository->save($transaction);

        return $transaction;
    }

    private function renewReservation(Booking $booking, ReservesBookingCapacity $gateway): Booking
    {
        $now = $this->clock->now();
        $event = $this->eventRepository?->find($booking->eventId);
        $booked = $this->bookingRepository->getTicketBookingsForEvent($booking->eventId, excludeBooking: $booking->id);
        $unavailable = 'The booked places are no longer available.';
        if ($event === null || $event->tickets === null || $event->isPast($now)
            || !$event->canBookAt($now, $booked)->allowed
            || ($event->overallCapacity !== null && $booked->getTotalBookedCount() + $booking->countAttendees() > $event->overallCapacity)) {
            throw new \DomainException($unavailable);
        }
        try {
            (new CheckTicketAvailibility())->perform($booking->attendees, $booked, $event->tickets, $now);
        } catch (\DomainException|\InvalidArgumentException $exception) {
            throw new \DomainException($unavailable, previous: $exception);
        }

        $renewed = $booking->withPaymentReservation($now->modify(sprintf('+%d minutes', $gateway->reservationMinutes())))
            ->withBookingStatus(BookingStatus::PENDING);
        $this->bookingRepository->renewPaymentReservation($renewed, $booking);
        return $renewed;
    }

    private function findReusableTransaction(BookingId $bookingId, PaymentGateway $gateway): ?Transaction
    {
        $transactions = $this->transactionRepository->findByBookingId($bookingId)->toArray();

        usort(
            $transactions,
            static fn(Transaction $left, Transaction $right): int =>
                $right->createdAt <=> $left->createdAt
        );

        $now = $this->clock->now();

        foreach ($transactions as $transaction) {
            if ($transaction->gateway !== $gateway->getId()) {
                continue;
            }

            $resolved = $transaction;

            if ($transaction->status === TransactionStatus::PENDING) {
                $resolved = $gateway->verifyPayment($transaction);
                if ($this->transactionChanged($transaction, $resolved)) {
                    $this->transactionRepository->save($resolved);
                }
            }

            if ($resolved->status !== TransactionStatus::PENDING) {
                continue;
            }

            if ($resolved->hasExpiredAt($now)) {
                if ($resolved->gateway === 'mollie') {
                    throw new \DomainException('The previous payment is still being processed.');
                }

                $expired = $resolved->expire();
                $this->transactionRepository->save($expired);
                continue;
            }

            if ($resolved->checkoutUrl === null) {
                throw new \DomainException('The previous payment is still being processed.');
            }

            return $resolved;
        }

        return null;
    }

    private function outstandingAmount(\Contexis\Events\Booking\Domain\Booking $booking, BookingId $bookingId): Price
    {
        $paidCents = 0;
        foreach ($this->transactionRepository->findByBookingId($bookingId) as $transaction) {
            if ($transaction->status === TransactionStatus::PAID) {
                $paidCents += $transaction->amount->amountCents;
            }
        }

        return Price::from(
            max(0, $booking->priceSummary->finalPrice->amountCents - $paidCents),
            $booking->priceSummary->finalPrice->currency,
        );
    }

    private function transactionChanged(Transaction $original, Transaction $resolved): bool
    {
        return $original->status !== $resolved->status
            || $this->formatDate($original->expiresAt) !== $this->formatDate($resolved->expiresAt);
    }

    private function formatDate(?\DateTimeImmutable $value): ?string
    {
        return $value?->format(DATE_ATOM);
    }
}
