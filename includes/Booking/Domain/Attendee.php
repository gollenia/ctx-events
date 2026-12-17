<?php
declare(strict_types=1);

namespace Contexis\Events\Booking\Domain;

use Contexis\Events\Booking\Domain\Enums\AttendeeStatus;
use Contexis\Events\Booking\Domain\ValueObjects\AttendeeId;
use Contexis\Events\Event\Domain\ValueObjects\TicketId;
use Contexis\Events\Shared\Domain\ValueObjects\PersonName;
use Contexis\Events\Shared\Domain\ValueObjects\Price;
use DateTimeImmutable;

final readonly class Attendee
{
	/** @param array<string, mixed> $metadata */
    public function __construct(
        public TicketId $ticketId,
		public Price $ticketPrice,
		public ?PersonName $name,
        public ?DateTimeImmutable $birthDate = null,
        public array $metadata = [],
        public AttendeeStatus $status = AttendeeStatus::ACTIVE,
        public ?AttendeeId $id = null,
    ) {
    }

    public function matchesPerson(self $other): bool
    {
        if ($this->name === null || $other->name === null || $this->status === AttendeeStatus::CANCELLED) {
            return false;
        }
        $first = self::normalizeName($this->name->firstName);
        $last = self::normalizeName($this->name->lastName);

        return $first !== '' && $last !== ''
            && $first === self::normalizeName($other->name->firstName)
            && $last === self::normalizeName($other->name->lastName)
            && ($this->birthDate === null || $other->birthDate === null
                || $this->birthDate->format('Y-m-d') === $other->birthDate->format('Y-m-d'));
    }

    private static function normalizeName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));
    }

    public function isActive(): bool
    {
        return $this->status === AttendeeStatus::ACTIVE;
    }

    public function cancel(Price $cancellationPrice): self
    {
        return clone($this, [
            'ticketPrice' => $cancellationPrice,
            'status' => AttendeeStatus::CANCELLED,
        ]);
    }

	public function checkIn(): self
	{
		return clone($this, [
			'status' => AttendeeStatus::CHECKED_IN,
		]);
	}
}