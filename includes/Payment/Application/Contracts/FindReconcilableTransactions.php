<?php

declare(strict_types=1);

namespace Contexis\Events\Payment\Application\Contracts;

use Contexis\Events\Payment\Domain\Transaction;

interface FindReconcilableTransactions
{
    /** @return list<\Contexis\Events\Booking\Domain\ValueObjects\BookingId> */
    public function findDueReservations(\DateTimeImmutable $now): array;

    /** @return Transaction[] */
    public function findPendingForReconciliation(\DateTimeImmutable $now): array;

    /** @return list<Transaction> */
    public function findExpiredTransactionsForPendingBookings(): array;
}
