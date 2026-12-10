<?php

declare(strict_types=1);

namespace Contexis\Events\Payment\Application\Services;

use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Payment\Domain\ReservesBookingCapacity;
use Contexis\Events\Payment\Domain\Transaction;
use Contexis\Events\Payment\Domain\TransactionRepository;
use Contexis\Events\Shared\Domain\ValueObjects\Price;

final readonly class StartReservedPayment
{
    public function __construct(private BookingRepository $bookings, private TransactionRepository $transactions)
    {
    }

    public function execute(Booking $booking, ReservesBookingCapacity $gateway, Price $amount): Transaction
    {
        $id = $booking->id ?? throw new \LogicException('Cannot charge an unsaved booking.');
        $attempt = $booking->paymentAttemptInProgress ?? count($this->transactions->findByBookingId($id));
        $this->bookings->recordPaymentAttempt($id, $attempt);

        $transaction = $gateway->initiateReservedPayment($booking, $amount, $attempt);
        $externalId = $transaction->externalId ?? throw new \RuntimeException('Missing checkout reference.');
        $stored = $this->transactions->findByExternalId($externalId);
        if ($stored === null) {
            $this->transactions->save($transaction);
        }

        $this->bookings->recordPaymentAttempt($id, null);
        return $stored ?? $transaction;
    }
}
