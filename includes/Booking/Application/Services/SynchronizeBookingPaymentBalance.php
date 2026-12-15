<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\Services;

use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\Enums\BookingLogEvent;
use Contexis\Events\Booking\Domain\Enums\BookingLogLevel;
use Contexis\Events\Booking\Domain\ValueObjects\LogEntry;
use Contexis\Events\Communication\Application\Contracts\BookingEmailTrigger;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;
use Contexis\Events\Payment\Domain\Enums\TransactionStatus;
use Contexis\Events\Payment\Domain\ReservesBookingCapacity;
use Contexis\Events\Payment\Domain\Transaction;
use Contexis\Events\Payment\Application\Services\StartReservedPayment;
use Contexis\Events\Payment\Domain\GatewayRepository;
use Contexis\Events\Payment\Domain\TransactionRepository;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\Contracts\CurrentActorProvider;
use Contexis\Events\Shared\Domain\ValueObjects\Price;

/** Keeps the outstanding payment balance aligned with an edited booking. */
final class SynchronizeBookingPaymentBalance
{
    public function __construct(
        private TransactionRepository $transactionRepository,
        private GatewayRepository $gatewayRepository,
        private BookingRepository $bookingRepository,
        private BookingEmailTrigger $bookingEmailTrigger,
        private Clock $clock,
        private CurrentActorProvider $currentActorProvider,
    ) {
    }

    public function execute(Booking $before, Booking $after): void
    {
        $beforeAmount = $before->priceSummary->finalPrice;
        $afterAmount = $after->priceSummary->finalPrice;

        if ($beforeAmount->equals($afterAmount) || $after->id === null) {
            return;
        }

        $transactions = $this->transactionRepository->findByBookingId($after->id)->toArray();
        $paidCents = 0;
        foreach ($transactions as $transaction) {
            if ($transaction->status === TransactionStatus::PAID) {
                $paidCents += $transaction->amount->amountCents;
            }
        }

        if ($afterAmount->amountCents > $beforeAmount->amountCents) {
            $this->createPaymentAndNotify(
                $after,
                Price::from($afterAmount->amountCents - $beforeAmount->amountCents, $afterAmount->currency),
            );
            return;
        }

        // A lower total must never manufacture a negative transaction or refund.
        // Open payment requests are replaced with the actual outstanding balance.
        $this->cancelPendingTransactions($transactions);

        $outstandingCents = max(0, $afterAmount->amountCents - $paidCents);
        if ($outstandingCents > 0) {
            $this->createPaymentAndNotify($after, Price::from($outstandingCents, $afterAmount->currency));
            return;
        }

        $this->recordRefundDue($after, $paidCents);
    }

    public function prepareAddedAttendee(Booking $before, Booking $after): void
    {
        if ($before->priceSummary->finalPrice->equals($after->priceSummary->finalPrice) || $after->id === null) {
            return;
        }

        if ($before->paymentAttemptInProgress !== null) {
            throw new \DomainException('The previous payment is still being processed.');
        }

        $this->cancelPendingTransactions($this->transactionRepository->findByBookingId($after->id)->toArray());
        foreach ($this->transactionRepository->findByBookingId($after->id) as $transaction) {
            if ($transaction->status === TransactionStatus::PENDING) {
                throw new \DomainException('The previous payment is still being processed.');
            }
        }
    }

    public function synchronizeAddedAttendee(Booking $before, Booking $after): void
    {
        if ($before->priceSummary->finalPrice->equals($after->priceSummary->finalPrice) || $after->id === null) {
            return;
        }

        $paidCents = 0;
        foreach ($this->transactionRepository->findByBookingId($after->id) as $transaction) {
            if ($transaction->status === TransactionStatus::PAID) {
                $paidCents += $transaction->amount->toInt();
            }
        }

        $total = $after->priceSummary->finalPrice;
        if ($paidCents < $total->toInt() && $after->gateway !== null && $after->gateway !== ''
            && ($after->paymentReservationEndsAt === null || $after->paymentReservationEndsAt > $this->clock->now())) {
            $this->createPayment($after, $total->withAmount($total->toInt() - $paidCents));
            return;
        }

        $this->recordRefundDue($after, $paidCents);
    }

    private function recordRefundDue(Booking $booking, int $paidCents): void
    {
        $difference = $paidCents - $booking->priceSummary->finalPrice->toInt();
        if ($difference <= 0 || $booking->id === null) {
            return;
        }

        $updated = $booking->appendLogEntry(new LogEntry(
            eventType: BookingLogEvent::Updated,
            level: BookingLogLevel::Warning,
            actor: $this->currentActorProvider->current(),
            timestamp: $this->clock->now(),
            message: sprintf('The booking total was reduced. Refund %.2f externally.', $difference / 100),
        ));
        $this->bookingRepository->updateStatus($booking->id, $booking->status, $updated->logEntries);
    }

    /** @param list<\Contexis\Events\Payment\Domain\Transaction> $transactions */
    private function cancelPendingTransactions(array $transactions): void
    {
        foreach ($transactions as $transaction) {
            if ($transaction->status !== TransactionStatus::PENDING) {
                continue;
            }

            $gateway = $this->gatewayRepository->find($transaction->gateway);
            if ($gateway === null) {
                throw new \DomainException("Payment gateway not found: {$transaction->gateway}");
            }

            $this->transactionRepository->save($gateway->cancelPayment($transaction));
        }
    }

    private function createPaymentAndNotify(Booking $booking, Price $amount): void
    {
        if ($amount->isFree()) {
            return;
        }

        $transaction = $this->createPayment($booking, $amount);
        if ($transaction->checkoutUrl !== null) {
            $this->bookingEmailTrigger->trigger(EmailTrigger::BOOKING_PAYMENT_LINK, $transaction->bookingId);
        }
    }

    private function createPayment(Booking $booking, Price $amount): Transaction
    {
        $gatewayId = trim((string) $booking->gateway);
        $gateway = $this->gatewayRepository->find($gatewayId);
        if ($gateway === null) {
            throw new \DomainException("Payment gateway not found: {$gatewayId}");
        }

        if ($gateway instanceof ReservesBookingCapacity && $booking->paymentReservationEndsAt !== null) {
            $transaction = (new StartReservedPayment($this->bookingRepository, $this->transactionRepository))
                ->execute($booking, $gateway, $amount);
        } else {
            $transaction = $gateway->initiatePayment($booking, $amount);
            $this->transactionRepository->save($transaction);
        }

        $updated = $booking->appendLogEntry(new LogEntry(
            eventType: BookingLogEvent::Updated,
            level: BookingLogLevel::Info,
            actor: $this->currentActorProvider->current(),
            timestamp: $this->clock->now(),
            message: sprintf('Open payment of %.2f created after booking update.', $amount->amountCents / 100),
        ));
        $this->bookingRepository->updateStatus($transaction->bookingId, $booking->status, $updated->logEntries);

        return $transaction;
    }
}
