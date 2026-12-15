<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Application\DTOs;

use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Event\Domain\Event;
use Contexis\Events\Payment\Domain\TransactionCollection;
use Contexis\Events\Payment\Domain\Enums\TransactionStatus;
use Contexis\Events\Shared\Domain\ValueObjects\Price;
use Contexis\Events\Shared\Domain\ValueObjects\Address;

final readonly class TriggeredEmailContext
{
    public function __construct(
        public Booking $booking,
        public Event $event,
        public AttendeeCollection $attendees,
        public TransactionCollection $transactions,
        public ?string $eventLocationName = null,
        public ?string $eventSpeakerName = null,
        public ?string $cancellationReason = null,
        public ?EmailPaymentInformation $examplePayment = null,
        public ?Address $eventLocationAddress = null,
        public ?Price $cancellationFee = null,
    ) {
    }

    public function amountDue(): Price
    {
        $total = $this->booking->priceSummary->finalPrice;
        $balance = $total->toInt();
        foreach ($this->transactions as $transaction) {
            if ($transaction->status === TransactionStatus::PAID && $transaction->amount->currency->equals($total->currency)) {
                $balance -= $transaction->amount->toInt();
            }
        }

        return $total->withAmount(max(0, $balance));
    }
}
