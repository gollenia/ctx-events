<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Contexis\Events\Booking\Domain\Attendee;
use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\Enums\AttendeeStatus;
use Contexis\Events\Booking\Domain\ValueObjects\BookingReference;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Booking\Domain\ValueObjects\PriceSummary;
use Contexis\Events\Booking\Domain\ValueObjects\RegistrationData;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Event\Domain\ValueObjects\TicketId;
use Contexis\Events\Payment\Infrastructure\Gateways\Mollie\MolliePaymentDescription;
use Contexis\Events\Shared\Domain\ValueObjects\Email;
use Contexis\Events\Shared\Domain\ValueObjects\PersonName;

function get_post_field(string $field, int $id, string $context): string { return $GLOBALS['event_title']; }
function wp_strip_all_tags(string $text): string { return strip_tags($text); }
function __(string $text, string $domain): string { return $text; }
function _n(string $single, string $plural, int $count, string $domain): string { return $count === 1 ? $single : $plural; }

function sampleBooking(AttendeeCollection $attendees, PersonName $name): Booking
{
    return new Booking(BookingReference::fromString('TICK-APMZVW'), new Email('max@example.test'), $name,
        PriceSummary::free(), new DateTimeImmutable(), BookingStatus::PENDING, new RegistrationData([]),
        $attendees, 'mollie', null, null, EventId::from(1));
}
function attendee(AttendeeStatus $status): Attendee
{
    return new Attendee(TicketId::from('ticket'), PriceSummary::free()->finalPrice, null, status: $status);
}
function check(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }

$GLOBALS['event_title'] = 'Kinderfreizeit';
$booking = sampleBooking(AttendeeCollection::from(attendee(AttendeeStatus::ACTIVE), attendee(AttendeeStatus::CHECKED_IN), attendee(AttendeeStatus::CANCELLED)), PersonName::from('Max', 'Mustermann'));
check(MolliePaymentDescription::forBooking($booking) === 'Kinderfreizeit – 2 Tickets – Max Mustermann – #TICK-APMZVW', 'Expected event, non-cancelled tickets, booking name and reference.');
$single = sampleBooking(AttendeeCollection::from(attendee(AttendeeStatus::ACTIVE)), PersonName::from('Max', 'Mustermann'));
check(str_contains(MolliePaymentDescription::forBooking($single), '1 Ticket –'), 'Expected singular ticket label.');
$GLOBALS['event_title'] = str_repeat('Ä', 220);
$long = sampleBooking(AttendeeCollection::from(attendee(AttendeeStatus::ACTIVE)), PersonName::from(str_repeat('Ö', 220), 'Mustermann'));
$result = MolliePaymentDescription::forBooking($long);
check(mb_strlen($result) <= 255 && mb_check_encoding($result, 'UTF-8') && str_ends_with($result, ' – #TICK-APMZVW') && str_contains($result, '1 Ticket'), 'Long Unicode descriptions must preserve the ticket count and booking reference.');
$GLOBALS['event_title'] = '';
check(str_starts_with(MolliePaymentDescription::forBooking($single), 'Event – 1 Ticket'), 'Missing event title must use fallback.');
