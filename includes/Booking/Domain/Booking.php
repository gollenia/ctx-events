<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Domain;

use Contexis\Events\Booking\Domain\ValueObjects\BookingCode;
use Contexis\Events\Booking\Domain\Enums\AttendeeStatus;
use Contexis\Events\Booking\Domain\Enums\RegistrationMatch;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;
use Contexis\Events\Booking\Domain\ValueObjects\BookingNotesCollection;
use Contexis\Events\Booking\Domain\ValueObjects\BookingReference;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Booking\Domain\ValueObjects\LogEntry;
use Contexis\Events\Booking\Domain\ValueObjects\LogEntryCollection;
use Contexis\Events\Booking\Domain\ValueObjects\RegistrationData;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Payment\Domain\Coupon;
use Contexis\Events\Payment\Domain\TransactionCollection;
use Contexis\Events\Shared\Domain\ValueObjects\Email;
use Contexis\Events\Booking\Domain\ValueObjects\PriceSummary;
use Contexis\Events\Shared\Domain\ValueObjects\PersonName;
use DateTimeImmutable;

/**
 * @package Contexis\Events\Booking\Domain
 * @schema.booking
 */
final readonly class Booking
{
    public function __construct(
        public BookingReference $reference,
        public Email $email,
        public PersonName $name,
        public PriceSummary $priceSummary,
        public \DateTimeImmutable $bookingTime,
        public BookingStatus $status,
        public RegistrationData $registration,
        public AttendeeCollection $attendees,
        public ?string $gateway,
        public ?Coupon $coupon,
        public ?TransactionCollection $transactions,
        public EventId $eventId,
        public ?BookingId $id = null,
        public ?BookingNotesCollection $notes = null,
        public ?LogEntryCollection $logEntries = null,
        public ?DateTimeImmutable $paymentReservationEndsAt = null,
        public ?int $paymentAttemptInProgress = null,
    ) {
    }

    public function registrationMatch(Email $email, AttendeeCollection $requested): RegistrationMatch
    {
        if (!in_array($this->status, [BookingStatus::PENDING, BookingStatus::APPROVED], true)
            || strcasecmp($email->toString(), $this->email->toString()) !== 0) {
            return RegistrationMatch::NONE;
        }

        return match ($this->attendees->countMatchingPeople($requested)) {
            0 => RegistrationMatch::NONE,
            $requested->count() => RegistrationMatch::ALL_REQUESTED,
            default => RegistrationMatch::PARTIAL,
        };
    }

	public static function createPending(
		BookingReference $reference,
		Email $email,
		PersonName $name,
		DateTimeImmutable $bookingTime,
		EventId $eventId,
		RegistrationData $registration,
		AttendeeCollection $attendees,
		PriceSummary $priceSummary,
		string $gateway,
		?Coupon $coupon	= null
	): self {
		return new self(
			reference: $reference,
			email: $email,
			name: $name,
			priceSummary: $priceSummary,
			bookingTime: $bookingTime,
			status: BookingStatus::PENDING,
			registration: $registration,
			attendees: $attendees,
			gateway: $gateway,
			coupon: $coupon,
			transactions: null,
			eventId: $eventId,
		);
	}

	public function withPaymentReservation(DateTimeImmutable $endsAt): self
	{
		return clone($this, ['paymentReservationEndsAt' => $endsAt]);
	}

    public function withPaymentAttemptInProgress(?int $attempt): self
    {
        return clone($this, ['paymentAttemptInProgress' => $attempt]);
    }

	public function withId(BookingId $id): self
	{
		return clone($this, ['id' => $id]);
	}

	public function withPriceSummary(PriceSummary $priceSummary): self
	{
		return clone($this, ['priceSummary' => $priceSummary]);
	}

    public function appendLogEntry(LogEntry $entry): self
    {
        $logEntries = $this->logEntries ?? LogEntryCollection::empty();

        return clone($this, ['logEntries' => $logEntries->add($entry)]);
    }

    public function withBookingStatus(BookingStatus $status): self
    {
        return clone($this, ['status' => $status]);
    }

    public function withNotes(BookingNotesCollection $notes): self
    {
        return clone($this, ['notes' => $notes]);
    }

    public function withLogEntries(LogEntryCollection $logEntries): self
    {
        return clone($this, ['logEntries' => $logEntries]);
    }

	public function countAttendees(): int
	{
		return $this->attendees->countActive();
	}

	public function canAddAttendee(): bool
	{
		return $this->status !== BookingStatus::APPROVED && $this->canChangeAttendees();
	}

	public function canChangeAttendees(): bool
	{
		return $this->status !== BookingStatus::CANCELED;
	}

	public function ensureAttendeesCanBeChanged(): void
	{
		if (!$this->canChangeAttendees()) {
			throw new \DomainException('Attendees cannot be changed on a cancelled booking.');
		}
	}

	public function ensureAttendeeCanBeAdded(): void
	{
		$this->ensureAttendeesCanBeChanged();
		if (!$this->canAddAttendee()) {
			throw new \DomainException('Attendees cannot be added to a confirmed booking.');
		}
	}

	public function update(
		RegistrationData $registration,
		AttendeeCollection $attendees,
		string $gateway,
		BookingNotesCollection $notes,
		PriceSummary $priceSummary,
	): self {
		if (count($attendees) > count($this->attendees)) {
			$this->ensureAttendeeCanBeAdded();
		}

		$this->ensureLockedAttendeesAreRetained($attendees);

		return clone($this, [
			'email' => $registration->requireEmail(),
			'name' => $registration->requirePersonName(),
			'registration' => $registration,
			'attendees' => $attendees,
			'gateway' => $gateway,
			'notes' => $notes,
            'logEntries' => $this->logEntries,
			'priceSummary' => $priceSummary,
		]);
	}

	private function ensureLockedAttendeesAreRetained(AttendeeCollection $attendees): void
	{
		foreach ($this->attendees as $existing) {
			if ($this->canChangeAttendees() && $existing->status !== AttendeeStatus::CANCELLED) {
				continue;
			}

			$replacement = $existing->id === null
				? (in_array($existing, $attendees->toArray(), true) ? $existing : null)
				: $attendees->getById($existing->id);

			if ($replacement === null || $replacement->status !== $existing->status
				|| !$replacement->ticketId->equals($existing->ticketId)
				|| !$replacement->ticketPrice->equals($existing->ticketPrice)) {
				throw new \DomainException('Cancelled attendees or attendees of cancelled bookings cannot be removed or changed.');
			}
		}
	}

}
