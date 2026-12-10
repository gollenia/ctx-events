<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Application\DTOs;

use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Event\Domain\Event;
use Contexis\Events\Payment\Domain\TransactionCollection;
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
        public ?Address $eventLocationAddress = null,
    ) {
    }
}
