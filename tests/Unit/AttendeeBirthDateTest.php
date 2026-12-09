<?php

declare(strict_types=1);

use Contexis\Events\Booking\Application\Services\AttendeeFactory;
use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Infrastructure\Mapper\AttendeeMapper;
use Contexis\Events\Communication\Application\DTOs\TriggeredEmailContext;
use Contexis\Events\Communication\Infrastructure\TiptapDocumentRenderer;
use Contexis\Events\Payment\Domain\TransactionCollection;
use Tests\Support\FakeEventFactory;
use Tests\Support\FakeMailBookingFactory;

test('reads birthdate from new and updated attendee payloads', function () {
    $event = FakeEventFactory::create(801);
    $tickets = $event->tickets;
    $ticketId = $tickets->getTicketIds()[0];
    $factory = new AttendeeFactory();
    $attendees = $factory->fromPayload([['ticket_id' => $ticketId, 'metadata' => ['birthdate' => '2014-03-05']]], $tickets);
    $attendee = iterator_to_array($attendees)[0];

    expect($attendee->birthDate?->format('Y-m-d'))->toBe('2014-03-05');

    $updated = $factory->oneFromAdminPayload([
        'ticket_id' => $ticketId,
        'metadata' => ['birthdate' => '2015-04-06', 'birth_date' => '2014-03-05'],
    ], $tickets);
    expect($updated->birthDate?->format('Y-m-d'))->toBe('2015-04-06');
});

test('renders a persisted birthdate in the attendee table', function () {
    $event = FakeEventFactory::create(802);
    $attendee = AttendeeMapper::map([
        'ticket_id' => $event->tickets->getTicketIds()[0],
        'metadata' => json_encode(['birthdate' => '2014-03-05'], JSON_THROW_ON_ERROR),
    ]);
    $rendered = (new TiptapDocumentRenderer())->render(
        json_encode(['type' => 'doc', 'content' => [['type' => 'attendeeTable']]], JSON_THROW_ON_ERROR),
        new TriggeredEmailContext(
            booking: FakeMailBookingFactory::create($event->id),
            event: $event,
            attendees: AttendeeCollection::from($attendee),
            transactions: TransactionCollection::empty(),
            cancellationReason: null,
        ),
    );

    expect($rendered->html)->toContain('2014-03-05');
});

test('preserves legacy dates and does not restore cleared or invalid dates', function (array $metadata, ?string $expected) {
    $attendee = AttendeeMapper::map([
        'ticket_id' => 'ticket-1',
        'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
    ]);

    expect($attendee->birthDate?->format('Y-m-d'))->toBe($expected);
})->with([
    [['birth_date' => '2014-03-05'], '2014-03-05'],
    [['birthdate' => '', 'birth_date' => '2014-03-05'], null],
    [['birthdate' => '2014-02-31'], null],
]);
