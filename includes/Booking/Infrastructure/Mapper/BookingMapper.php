<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Infrastructure\Mapper;

use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\ValueObjects\BookingNote;
use Contexis\Events\Booking\Domain\ValueObjects\BookingNotesCollection;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;
use Contexis\Events\Booking\Domain\ValueObjects\LogEntry;
use Contexis\Events\Booking\Domain\ValueObjects\LogEntryCollection;
use Contexis\Events\Booking\Domain\ValueObjects\BookingReference;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Booking\Domain\ValueObjects\PriceSummary;
use Contexis\Events\Booking\Domain\ValueObjects\RegistrationData;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Payment\Domain\TransactionCollection;
use Contexis\Events\Shared\Domain\ValueObjects\Email;
use Contexis\Events\Shared\Domain\ValueObjects\PersonName;
use Contexis\Events\Shared\Infrastructure\Contracts\DatabaseMapper;

final class BookingMapper implements DatabaseMapper
{
	/**
	 * @param array<string, mixed> $data
	 */
	public static function map(array $data): Booking
	{
		$registration = self::getRegistrationData($data);
		$priceSummary = is_string($data['price_summary'] ?? null) ? json_decode($data['price_summary'], true) : null;

		$rawNotes = is_string($data['notes'] ?? null)
			? json_decode($data['notes'], true)
			: ($data['notes'] ?? []);
		$notes = BookingNotesCollection::from(...array_map(
			static fn(array $item): BookingNote => BookingNote::fromArray($item),
			$rawNotes ?? [],
		));
        $rawLogEntries = is_string($data['log'] ?? null)
            ? json_decode($data['log'], true)
            : ($data['log'] ?? []);
        $logEntries = LogEntryCollection::from(...array_map(
            static fn(array $item): LogEntry => LogEntry::fromArray($item),
            $rawLogEntries ?? [],
        ));

		return new Booking(
			reference: BookingReference::fromString($data['uuid']),
			email: $registration->requireEmail(),
			name: $registration->requirePersonName(),
			priceSummary: $priceSummary ? PriceSummary::fromArray($priceSummary) : null,
			bookingTime: \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $data['date'])
				?: new \DateTimeImmutable($data['date']),
			status: BookingStatus::from((int) $data['status']),
			registration: $registration,
			attendees: isset($data['attendees']) ? AttendeeCollection::from(...$data['attendees']) : AttendeeCollection::empty(),
			gateway: $data['gateway'] ?? null,
			coupon: CouponSnapshotMapper::fromValue(is_array($priceSummary) ? ($priceSummary['couponSnapshot'] ?? null) : null),
			transactions: isset($data['transactions']) ? TransactionCollection::from(...$data['transactions']) : TransactionCollection::empty(),
			eventId: EventId::from((int) $data['event_id']),
			id: BookingId::from((int) $data['id']),
			notes: $notes,
            logEntries: $logEntries,
            paymentAttemptInProgress: isset($data['payment_attempt_in_progress']) ? (int) $data['payment_attempt_in_progress'] : null,
            paymentReservationEndsAt: isset($data['payment_reservation_ends_at'])
                ? new \DateTimeImmutable($data['payment_reservation_ends_at'], new \DateTimeZone('UTC'))
                : null,
		);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private static function getRegistrationData(array $data): RegistrationData
	{
		$registration = is_string($data['registration']) ? json_decode($data['registration'], true) : ($data['registration'] ?? []);
		return new RegistrationData($registration ?? []);
	}


}
