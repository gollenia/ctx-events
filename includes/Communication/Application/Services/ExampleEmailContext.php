<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Application\Services;

use Contexis\Events\Booking\Domain\Attendee;
use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\ValueObjects\BookingReference;
use Contexis\Events\Booking\Domain\ValueObjects\PriceSummary;
use Contexis\Events\Booking\Domain\ValueObjects\RegistrationData;
use Contexis\Events\Communication\Application\DTOs\EmailPaymentInformation;
use Contexis\Events\Communication\Application\DTOs\TriggeredEmailContext;
use Contexis\Events\Event\Domain\Enums\EventStatus;
use Contexis\Events\Event\Domain\Event;
use Contexis\Events\Event\Domain\Ticket;
use Contexis\Events\Event\Domain\TicketCollection;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Event\Domain\ValueObjects\EventViewConfig;
use Contexis\Events\Event\Domain\ValueObjects\EventForms;
use Contexis\Events\Event\Domain\ValueObjects\TicketId;
use Contexis\Events\Form\Domain\FormId;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Payment\Domain\Transaction;
use Contexis\Events\Payment\Domain\TransactionCollection;
use Contexis\Events\Payment\Domain\ValueObjects\BankData;
use Contexis\Events\Shared\Domain\ValueObjects\AuthorId;
use Contexis\Events\Shared\Domain\ValueObjects\Currency;
use Contexis\Events\Shared\Domain\ValueObjects\Email;
use Contexis\Events\Shared\Domain\ValueObjects\PersonName;
use Contexis\Events\Shared\Domain\ValueObjects\Price;

/** Creates self-contained, fictitious data without accessing bookings or payment providers. */
final class ExampleEmailContext
{
    public function create(BookingStatus $status = BookingStatus::PENDING): TriggeredEmailContext
    {
        $now = new \DateTimeImmutable();
        $eventId = EventId::from(1);
        $price = Price::from(2500, Currency::fromCode('EUR'));
        $zero = Price::from(0, $price->currency);
        $ticketId = TicketId::from('example-ticket');
        $ticket = new Ticket($ticketId, 'Example ticket', null, $price, 100, true, null, null, 0, 0, 1, 10);
        $attendees = AttendeeCollection::from(
            new Attendee($ticketId, $price, PersonName::from('Anna', 'Example'), new \DateTimeImmutable('2015-05-10')),
            new Attendee($ticketId, $price, PersonName::from('Alex', 'Example'), new \DateTimeImmutable('2017-08-20')),
        );
        $event = new Event(
            id: $eventId, status: EventStatus::Published, name: 'Example event',
            startDate: $now->modify('+30 days')->setTime(10, 0), endDate: $now->modify('+30 days')->setTime(16, 0),
            createdAt: $now, eventViewConfig: new EventViewConfig(), authorId: AuthorId::from(1),
            tickets: TicketCollection::from($ticket), currency: $price->currency,
            forms: new EventForms(bookingForm: null, attendeeForm: FormId::from(1)),
        );
        $total = Price::from(5000, $price->currency);
        $booking = Booking::createPending(
            reference: BookingReference::fromString('TEST-1001'), email: new Email('booking@example.test'),
            name: PersonName::from('Max', 'Example'), bookingTime: $now, eventId: $eventId,
            registration: new RegistrationData(['first_name' => 'Max', 'last_name' => 'Example', 'email' => 'booking@example.test', 'phone' => '+43 000 000000']),
            attendees: $attendees, priceSummary: PriceSummary::fromValues($total, $zero, $zero), gateway: 'offline',
        )->withBookingStatus($status);
        $transaction = Transaction::forBankTransfer(
            BookingId::from(1), $total, 'offline', new BankData('Example organisation', 'TEST IBAN', 'TEST BIC', 'Example bank'),
        );

        return new TriggeredEmailContext(
            booking: $booking, event: $event, attendees: $attendees, transactions: TransactionCollection::empty(),
            eventLocationName: 'Example location', eventSpeakerName: 'Sam Example', cancellationReason: 'Example cancellation reason',
            examplePayment: new EmailPaymentInformation($transaction, 'Bank transfer'),
        );
    }
}
