<?php
declare(strict_types=1);

namespace Contexis\Events\Booking\Application\UseCases;

use Contexis\Events\Booking\Application\DTOs\CreateBookingRequest;
use Contexis\Events\Booking\Application\DTOs\BookingReminder;
use Contexis\Events\Communication\Domain\Enums\EmailTarget;
use Contexis\Events\Booking\Application\DTOs\ExistingBookingNotice;
use Contexis\Events\Booking\Application\Services\CheckExistingBooking;
use Contexis\Events\Event\Domain\Enums\BookingDenyReason;
use Contexis\Events\Booking\Application\Contracts\BookingCapacityLock;
use Contexis\Events\Booking\Application\DTOs\CreateBookingResponse;
use Contexis\Events\Booking\Application\Contracts\BookingReferenceSettingsProvider;
use Contexis\Events\Booking\Application\Contracts\ReferenceGenerator;
use Contexis\Events\Booking\Application\Contracts\BookingWriter;
use Contexis\Events\Booking\Application\Services\AttendeeFactory;
use Contexis\Events\Booking\Application\Services\BookingTokenValidator;
use Contexis\Events\Communication\Application\BookingEmailWarnings;
use Contexis\Events\Communication\Application\Contracts\BookingEmailTrigger;
use Contexis\Events\Communication\Application\DTOs\BookingEmailResult;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;
use Contexis\Events\Booking\Domain\Services\CalculateBookingPrice;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\Enums\BookingLogEvent;
use Contexis\Events\Booking\Domain\Enums\BookingLogLevel;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\ValueObjects\LogEntry;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Booking\Domain\ValueObjects\RegistrationData;
use Contexis\Events\Event\Application\Service\CheckTicketAvailibility;
use Contexis\Events\Event\Domain\EventRepository;
use Contexis\Events\Form\Domain\FormRepository;
use Contexis\Events\Form\Domain\BookingForm;
use Contexis\Events\Form\Domain\Fields\DateDetails;
use Contexis\Events\Payment\Domain\Coupon;
use Contexis\Events\Payment\Domain\CouponEligibility;
use Contexis\Events\Payment\Domain\CouponRepository;
use Contexis\Events\Payment\Domain\GatewayRepository;
use Contexis\Events\Payment\Domain\ReservesBookingCapacity;
use Contexis\Events\Payment\Application\Services\StartReservedPayment;
use Contexis\Events\Payment\Domain\TransactionRepository;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\Contracts\CurrentActorProvider;
use Contexis\Events\Shared\Domain\ValueObjects\Currency;
use Contexis\Events\Shared\Domain\ValueObjects\Price;
use Contexis\Events\Shared\Domain\ValueObjects\Actor;

final class CreateBooking
{
    public function __construct(
        private BookingRepository $bookingRepository,
        private EventRepository $eventRepository,
        private GatewayRepository $gatewayRepository,
        private TransactionRepository $transactionRepository,
        private ReferenceGenerator $referenceGenerator,
        private BookingWriter $bookingWriter,
        private BookingReferenceSettingsProvider $bookingReferenceSettingsProvider,
        private AttendeeFactory $attendeeFactory,
        private Clock $clock,
        private CurrentActorProvider $currentActorProvider,
        private BookingEmailTrigger $bookingEmailTrigger,
        private CheckTicketAvailibility $checkTicketAvailibility,
		private CalculateBookingPrice $calculateBookingPrice,
		private CouponRepository $couponRepository,
        private CouponEligibility $couponEligibility,
		private BookingTokenValidator $tokenValidator,
		private FormRepository $formRepository,
        private CheckExistingBooking $existingBooking,
        private ?BookingCapacityLock $capacityLock = null,
    ) {}

    public function execute(CreateBookingRequest $request): CreateBookingResponse|ExistingBookingNotice
    {
        $create = fn () => $this->create($request);
        $result = $this->capacityLock === null ? $create() : $this->capacityLock->run($request->eventId, $create);
        if (!$result instanceof BookingReminder) {
            return $result;
        }

        // Claim the reminder under the capacity lock, but release it before sending mail.
        $this->bookingEmailTrigger->trigger($result->trigger, $result->bookingId, onlyTarget: EmailTarget::CUSTOMER);
        return ExistingBookingNotice::CHECK_EMAIL;
    }

    private function create(CreateBookingRequest $request): CreateBookingResponse|ExistingBookingNotice|BookingReminder
    {
		if ($request->token === null) {
			throw new \DomainException('Booking token is required.');
		}

        $this->tokenValidator->perform($request->eventId, $request->token);

		if (!$request->consent) {
			throw new \DomainException('Consent is required.');
		}

        $now = $this->clock->now();
        $event = $this->eventRepository->find($request->eventId);

        if ($event === null) {
            throw new \DomainException('Event not found.');
        }

        $ticketBookingsMap = $this->bookingRepository->getTicketBookingsForEvent($request->eventId);
        $decision = $event->canBookAt($now, $ticketBookingsMap);

        if (!$decision->allowed && $decision->reason !== BookingDenyReason::SOLD_OUT) {
            throw new \DomainException('Event is not bookable: ' . $decision->reason->name);
        }

        $bookingFormId = $event->forms?->bookingForm;
        if ($bookingFormId === null || !$this->formRepository->find($bookingFormId) instanceof BookingForm) {
            throw new \DomainException('A registration form is required for booking.');
        }

        $availableTickets = $event->tickets;
        $attendeePayloads = $this->validateAttendeeAgeLimits($request->attendees, $event);
        $attendees = $this->attendeeFactory->fromPayload($attendeePayloads, $availableTickets);

        $registration = new RegistrationData($request->registration);
        $email = $registration->requireEmail();
        $name = $registration->requirePersonName();

        if ($event->forms->hasAttendeeForm()) {
            $notice = $this->existingBooking->check($event->id, $email, $attendees);
            if ($notice !== null) {
                return $notice;
            }
        }
        if (!$decision->allowed) {
            throw new \DomainException('Event is not bookable: ' . $decision->reason->name);
        }

        $this->checkTicketAvailibility->perform($attendees, $ticketBookingsMap, $availableTickets, $now);

        $currency = $event->currency ?? Currency::fromCode('EUR');
        $coupon = $this->resolveCoupon($request->couponCode, $event, $now);
        $donation = $this->resolveDonation($request->donationAmount, $event->donationEnabled, $currency);

        $priceSummary = $this->calculateBookingPrice->perform(
			availableTickets: $availableTickets,
			coupon: $coupon,
			attendees: $attendees,
			donation: $donation,
			currency: $currency,
		);

        $gateway = null;
        if (!$priceSummary->isFree()) {
            $gateway = $this->gatewayRepository->find($request->gateway);
            if ($gateway === null) {
                throw new \DomainException("Payment gateway not found: {$request->gateway}");
            }
        }
        $referenceSettings = $this->bookingReferenceSettingsProvider->forEvent($request->eventId);
        $reference = $this->referenceGenerator->create(
            $referenceSettings->prefix,
            $referenceSettings->suffix,
        );

        $booking = Booking::createPending(
            reference: $reference,
            email: $email,
            name: $name,
            bookingTime: $now,
            eventId: $request->eventId,
            registration: $registration,
            attendees: $attendees,
            priceSummary: $priceSummary,
            gateway: $request->gateway,
            coupon: $coupon,
        )->appendLogEntry(new LogEntry(
            eventType: BookingLogEvent::Created,
            level: BookingLogLevel::Info,
            actor: $this->currentActorProvider->current(),
            timestamp: $now,
        ));

        $autoApprove = $event->autoApproveFreeBookings && $priceSummary->hasOnlyFreeTicketsAndNoOutstandingAmount();
        if ($autoApprove) {
            $booking = $booking->withBookingStatus(BookingStatus::APPROVED)->appendLogEntry(new LogEntry(
                eventType: BookingLogEvent::Approved,
                level: BookingLogLevel::Success,
                actor: Actor::system('Automatic approval'),
                timestamp: $now,
            ));
        }

        if ($gateway instanceof ReservesBookingCapacity) {
            $booking = $booking->withPaymentReservation($now->modify(sprintf('+%d minutes', $gateway->reservationMinutes())));
        }

        $bookingId = $this->bookingWriter->save($booking);
        $booking = $booking->withId($bookingId);

        if ($gateway instanceof ReservesBookingCapacity) {
            $transaction = (new StartReservedPayment($this->bookingRepository, $this->transactionRepository))
                ->execute($booking, $gateway, $priceSummary->finalPrice);
        } elseif ($gateway !== null) {
            $transaction = $gateway->initiatePayment($booking);
            $this->transactionRepository->save($transaction);
        }

        $emailResult = $this->bookingEmailTrigger->trigger(
            $autoApprove
                ? EmailTrigger::BOOKING_CONFIRMED_MANUAL
                : ($priceSummary->isFree() || $request->gateway === 'offline'
                    ? EmailTrigger::BOOKING_PENDING_MANUAL
                    : EmailTrigger::BOOKING_CREATED_ONLINE),
            $bookingId,
        );
        $responsibleEmailResult = $this->bookingEmailTrigger->trigger(
            EmailTrigger::RESPONSIBLE_BOOKING_CREATED,
            $bookingId,
        );
        $emailResult = new BookingEmailResult([
            ...$emailResult->deliveries,
            ...$responsibleEmailResult->deliveries,
        ]);

        $logEntries = BookingEmailWarnings::appendToLogEntries(
            $booking->logEntries,
            $emailResult,
            $now,
        );

        if ($logEntries !== $booking->logEntries) {
            $this->bookingRepository->updateStatus($bookingId, $booking->status, $logEntries);
        }

        return CreateBookingResponse::from($reference, $transaction ?? null, $emailResult);
    }

    private function resolveCoupon(?string $couponCode, \Contexis\Events\Event\Domain\Event $event, \DateTimeImmutable $now): ?Coupon
    {
        if ($couponCode === null || $couponCode === '') {
            return null;
        }

        $coupon = $this->couponRepository->findByCode($couponCode);
        if ($coupon === null) {
            throw new \DomainException('Coupon not found.');
        }
        $this->couponEligibility->assertApplicable($coupon, $event, $now);
        return $coupon;
    }

    private function resolveDonation(?int $amountCents, bool $donationEnabled, Currency $currency): ?Price
    {
        if (!$amountCents) {
            return null;
        }

        if (!$donationEnabled) {
            throw new \DomainException('This event does not accept donations.');
        }

        return Price::from($amountCents, $currency);
    }

    /**
     * Validates the date field explicitly marked to inherit the event's age limits
     * and stores it under the legacy birth_date metadata key as well.
     *
     * @param array<array<string, mixed>> $attendees
     * @return array<array<string, mixed>>
     */
    private function validateAttendeeAgeLimits(array $attendees, \Contexis\Events\Event\Domain\Event $event): array
    {
        if ($event->forms?->attendeeForm === null) {
            return $attendees;
        }

        $form = $this->formRepository->find($event->forms->attendeeForm);
        if ($form === null) {
            return $attendees;
        }

        $birthDateField = null;
        foreach ($form->fields as $field) {
            if ($field->details instanceof DateDetails && $field->details->useEventAgeLimits) {
                $birthDateField = $field;
                break;
            }
        }

        if ($birthDateField === null) {
            return $attendees;
        }

        $minimumBirthDate = $event->maximumAge === null
            ? null
            : $event->startDate->setTime(0, 0)->modify('-' . ($event->maximumAge + 1) . ' years')->modify('+1 day');
        $maximumBirthDate = $event->minimumAge === null
            ? null
            : $event->startDate->setTime(0, 0)->modify('-' . $event->minimumAge . ' years');

        foreach ($attendees as $index => $attendee) {
            $metadata = is_array($attendee['metadata'] ?? null) ? $attendee['metadata'] : [];
            $value = $metadata[$birthDateField->name] ?? null;
            $birthDate = is_string($value)
                ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value)
                : false;

            if ($birthDate === false) {
                throw new \DomainException('A valid birth date is required for each attendee.');
            }

            if ($minimumBirthDate !== null && $birthDate < $minimumBirthDate) {
                throw new \DomainException('An attendee exceeds the maximum age for this event.');
            }

            if ($maximumBirthDate !== null && $birthDate > $maximumBirthDate) {
                throw new \DomainException('An attendee does not meet the minimum age for this event.');
            }

            $metadata['birth_date'] = $birthDate->format('Y-m-d');
            $attendees[$index]['metadata'] = $metadata;
        }

        return $attendees;
    }
}
