<?php

declare(strict_types=1);

namespace Contexis\Events\Payment\Application\UseCases;

use Contexis\Events\Payment\Application\Contracts\FindReconcilableTransactions;
use Contexis\Events\Booking\Application\Contracts\BookingCapacityLock;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Payment\Domain\ReservesBookingCapacity;
use Contexis\Events\Payment\Application\Services\StartReservedPayment;
use Contexis\Events\Payment\Application\Services\SyncBookingFromTransaction;
use Contexis\Events\Payment\Domain\GatewayRepository;
use Contexis\Events\Payment\Domain\Enums\TransactionStatus;
use Contexis\Events\Payment\Domain\Transaction;
use Contexis\Events\Payment\Domain\TransactionRepository;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\ValueObjects\Actor;

final class ReconcilePendingTransactions
{
    public function __construct(
        private FindReconcilableTransactions $findReconcilableTransactions,
        private TransactionRepository $transactionRepository,
        private GatewayRepository $gatewayRepository,
        private SyncBookingFromTransaction $syncBookingFromTransaction,
        private Clock $clock,
        private ?BookingRepository $bookings = null,
        private ?BookingCapacityLock $capacityLock = null,
    ) {
    }

    public function execute(): int
    {
        $now = $this->clock->now();
        $transactions = $this->findReconcilableTransactions->findPendingForReconciliation($now);
        $updated = 0;

        foreach ($transactions as $transaction) {
            if ($this->bookings?->find($transaction->bookingId)?->paymentReservationEndsAt !== null) {
                continue;
            }

            try {
                $resolvedTransaction = $this->resolveTransaction($transaction, $now);
            } catch (\Exception) {
                continue;
            }

            if ($resolvedTransaction->status === $transaction->status) {
                continue;
            }

            $this->transactionRepository->save($resolvedTransaction);
            $this->syncBookingFromTransaction->execute(
                $resolvedTransaction,
                Actor::system('Transaction reconciliation')
            );
            $updated++;
        }

        foreach ($this->findReconcilableTransactions->findDueReservations($now) as $bookingId) {
            $booking = $this->bookings?->find($bookingId);
            if ($booking === null || $this->capacityLock === null) {
                continue;
            }

            try {
                $updated += $this->capacityLock->run($booking->eventId, fn (): int => $this->reconcileReservation($bookingId));
            } catch (\RuntimeException) {
                // A concurrent checkout or temporary database failure can be retried on the next run.
                continue;
            }
        }

        foreach ($this->findReconcilableTransactions->findExpiredTransactionsForPendingBookings() as $transaction) {
            $synchronize = fn () => $this->syncBookingFromTransaction->reconcilePreviouslyExpired(
                $transaction,
                Actor::system('Transaction reconciliation'),
            );
            $booking = $this->bookings?->find($transaction->bookingId);
            if ($booking === null || $this->capacityLock === null) {
                $synchronize();
                continue;
            }

            try {
                $this->capacityLock->run($booking->eventId, $synchronize);
            } catch (\RuntimeException) {
                continue;
            }
        }

        return $updated;
    }

    private function reconcileReservation(BookingId $bookingId): int
    {
        $booking = $this->bookings?->find($bookingId);
        if ($booking === null || $booking->status !== BookingStatus::PENDING
            || $booking->paymentReservationEndsAt === null
            || $booking->paymentReservationEndsAt > $this->clock->now()) {
            return 0;
        }

        $gateway = $this->gatewayRepository->find($booking->gateway ?? '');
        $transactions = $this->transactionRepository->findByBookingId($bookingId)->toArray();
        if ($booking->paymentAttemptInProgress !== null) {
            if (!$gateway instanceof ReservesBookingCapacity) {
                return 0;
            }
            try {
                $outstanding = $booking->priceSummary->finalPrice;
                foreach ($transactions as $transaction) {
                    if ($transaction->status === TransactionStatus::PAID) {
                        $outstanding = $outstanding->subtract($transaction->amount);
                    }
                }
                (new StartReservedPayment($this->bookings, $this->transactionRepository))->execute($booking, $gateway, $outstanding);
                $transactions = $this->transactionRepository->findByBookingId($bookingId)->toArray();
            } catch (\Exception) {
                return 0;
            }
        }

        $updated = 0;
        foreach ($transactions as $transaction) {
            if ($transaction->status !== TransactionStatus::PENDING || $gateway === null) {
                continue;
            }

            try {
                $resolved = $gateway->verifyPayment($transaction);
                if ($resolved->status === TransactionStatus::PENDING) {
                    $resolved = $gateway->cancelPayment($resolved);
                }
            } catch (\Exception) {
                continue;
            }

            if ($resolved->status !== $transaction->status) {
                $this->transactionRepository->save($resolved);
                $updated++;
            }
        }

        $this->syncBookingFromTransaction->expireReservation($bookingId, Actor::system('Transaction reconciliation'));
        return $updated;
    }

    private function resolveTransaction(Transaction $transaction, \DateTimeImmutable $now): Transaction
    {
        if ($transaction->isOffline()) {
            return $transaction->hasExpiredAt($now)
                ? $transaction->expire()
                : $transaction;
        }

        $gateway = $this->gatewayRepository->find($transaction->gateway);

        if ($gateway === null) {
            return $transaction->hasExpiredAt($now)
                ? $transaction->expire()
                : $transaction;
        }

        return $gateway->verifyPayment($transaction);
    }
}
