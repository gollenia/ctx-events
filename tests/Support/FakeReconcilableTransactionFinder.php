<?php
declare(strict_types=1);

namespace Tests\Support;

use Contexis\Events\Payment\Application\Contracts\FindReconcilableTransactions;
use Contexis\Events\Payment\Domain\Transaction;

final class FakeReconcilableTransactionFinder implements FindReconcilableTransactions
{
    /**
     * @param Transaction[] $transactions
     * @param list<\Contexis\Events\Booking\Domain\ValueObjects\BookingId> $dueReservations
     */
    public function __construct(private array $transactions, private array $dueReservations = [])
    {
    }

    public function findDueReservations(\DateTimeImmutable $now): array
    {
        return $this->dueReservations;
    }

    public function findPendingForReconciliation(\DateTimeImmutable $now): array
    {
        return array_values(array_filter(
            $this->transactions,
            static fn(Transaction $transaction): bool => $transaction->status === \Contexis\Events\Payment\Domain\Enums\TransactionStatus::PENDING
                && $transaction->hasExpiredAt($now)
        ));
    }

    public function findExpiredTransactionsForPendingBookings(): array
    {
        return array_values(array_filter(
            $this->transactions,
            static fn (Transaction $transaction): bool => $transaction->status === \Contexis\Events\Payment\Domain\Enums\TransactionStatus::EXPIRED,
        ));
    }
}
