<?php

declare(strict_types=1);

use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Domain\Attendee;
use Contexis\Events\Communication\Application\DTOs\TriggeredEmailContext;
use Contexis\Events\Communication\Infrastructure\EmailTemplateTokenReplacer;
use Contexis\Events\Communication\Infrastructure\TiptapDocumentRenderer;
use Contexis\Events\Communication\Infrastructure\TiptapEmailBodyRenderer;
use Contexis\Events\Form\Domain\BookingForm;
use Contexis\Events\Form\Domain\Enums\FormType;
use Contexis\Events\Form\Domain\Enums\InputType;
use Contexis\Events\Form\Domain\Fields\FormField;
use Contexis\Events\Form\Domain\Fields\FormFieldCollection;
use Contexis\Events\Form\Domain\Fields\InputDetails;
use Contexis\Events\Payment\Domain\TransactionCollection;
use Contexis\Events\Shared\Domain\ValueObjects\PersonName;
use Tests\Support\FakeEventFactory;
use Tests\Support\FakeFormRepository;
use Tests\Support\FakeMailBookingFactory;

test('renders legacy mail bodies as plain text with replaced tokens', function () {
    $event = FakeEventFactory::create(701);
    $booking = FakeMailBookingFactory::create($event->id);
    $renderer = new TiptapEmailBodyRenderer(
        new TiptapDocumentRenderer(),
        new EmailTemplateTokenReplacer(),
    );

    $rendered = $renderer->render(
        'Hello {{booking.first_name}}',
        new TriggeredEmailContext(
            booking: $booking,
            event: $event,
            attendees: AttendeeCollection::empty(),
            transactions: TransactionCollection::empty(),
            cancellationReason: null,
        ),
    );

    expect($rendered->isHtml)->toBeFalse();
    expect($rendered->content)->toBe('Hello Max');
});

test('renders tiptap mail bodies as html with replaced tokens', function () {
    $event = FakeEventFactory::create(702);
    $booking = FakeMailBookingFactory::create($event->id);
    $renderer = new TiptapEmailBodyRenderer(
        new TiptapDocumentRenderer(),
        new EmailTemplateTokenReplacer(),
    );

    $rendered = $renderer->render(
        json_encode([
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        ['type' => 'text', 'text' => 'Hello '],
                        ['type' => 'text', 'text' => '{{booking.first_name}}'],
                        ['type' => 'text', 'text' => ' at '],
                        ['type' => 'text', 'text' => '{{event.name}}'],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR),
        new TriggeredEmailContext(
            booking: $booking,
            event: $event,
            attendees: AttendeeCollection::empty(),
            transactions: TransactionCollection::empty(),
            cancellationReason: null,
        ),
    );

    expect($rendered->isHtml)->toBeTrue();
    expect($rendered->content)->toContain('<p>', 'Hello Max', $event->name);
});

test('renders cancellation reason token when present', function () {
    $event = FakeEventFactory::create(703);
    $booking = FakeMailBookingFactory::create($event->id);
    $renderer = new TiptapEmailBodyRenderer(
        new TiptapDocumentRenderer(),
        new EmailTemplateTokenReplacer(),
    );

    $rendered = $renderer->render(
        'Reason: {{booking.cancellation_reason}}',
        new TriggeredEmailContext(
            booking: $booking,
            event: $event,
            attendees: AttendeeCollection::empty(),
            transactions: TransactionCollection::empty(),
            cancellationReason: 'Speaker is ill',
        ),
    );

    expect($rendered->content)->toBe('Reason: Speaker is ill');
});

test('renders headings, tables and color boxes from the mail editor', function () {
    $event = FakeEventFactory::create(704);
    $booking = FakeMailBookingFactory::create($event->id);
    $renderer = new TiptapEmailBodyRenderer(
        new TiptapDocumentRenderer(),
        new EmailTemplateTokenReplacer(),
    );

    $rendered = $renderer->render(
        json_encode([
            'type' => 'doc',
            'content' => [
                ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Details']]],
                ['type' => 'colorBox', 'attrs' => ['variant' => 'warning'], 'content' => [['type' => 'text', 'text' => 'Important notice']]],
                ['type' => 'table', 'content' => [[
                    'type' => 'tableRow',
                    'content' => [[
                        'type' => 'tableHeader',
                        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Name']]]],
                    ]],
                ]]],
            ],
        ], JSON_THROW_ON_ERROR),
        new TriggeredEmailContext(
            booking: $booking,
            event: $event,
            attendees: AttendeeCollection::empty(),
            transactions: TransactionCollection::empty(),
            cancellationReason: null,
        ),
    );

    expect($rendered->content)->toContain('<h2>Details</h2>', 'Important notice', '<table', '<th');
});

test('renders numbered lists and links in email documents', function () {
    $event = FakeEventFactory::create(705);
    $booking = FakeMailBookingFactory::create($event->id);
    $renderer = new TiptapDocumentRenderer();
    $body = json_encode([
        'type' => 'doc',
        'content' => [[
            'type' => 'orderedList',
            'content' => [[
                'type' => 'listItem',
                'content' => [[
                    'type' => 'paragraph',
                    'content' => [[
                        'type' => 'text', 'text' => 'More information',
                        'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.org/event']]],
                    ]],
                ]],
            ]],
        ]],
    ], JSON_THROW_ON_ERROR);
    $rendered = $renderer->render($body, new TriggeredEmailContext(
        booking: $booking,
        event: $event,
        attendees: AttendeeCollection::empty(),
        transactions: TransactionCollection::empty(),
        cancellationReason: null,
    ));

    expect($rendered->html)->toContain('<ol>', '<li>', 'href="https://example.org/event"', 'More information');
});

test('renders compact booking data tables in email documents', function () {
    $event = FakeEventFactory::create(706, ['_booking_form' => 706]);
    $booking = FakeMailBookingFactory::create($event->id);
    $form = new BookingForm(
        id: \Contexis\Events\Form\Domain\FormId::from(706),
        type: FormType::BOOKING,
        fields: FormFieldCollection::from(
            new FormField('first_name', 'Vorname', true, new InputDetails(InputType::TEXT)),
            new FormField('last_name', 'Nachname', true, new InputDetails(InputType::TEXT)),
        ),
        name: 'Buchungsformular',
        description: null,
    );
    $renderer = new TiptapDocumentRenderer(null, new FakeFormRepository($form));

    $rendered = $renderer->render(
        json_encode(['type' => 'doc', 'content' => [['type' => 'registrationData'], ['type' => 'attendeeTable']]], JSON_THROW_ON_ERROR),
        new TriggeredEmailContext(
            booking: $booking,
            event: $event,
            attendees: AttendeeCollection::from(new Attendee(
                ticketId: $event->tickets->toArray()[0]->id,
                ticketPrice: $event->tickets->toArray()[0]->price,
                name: PersonName::from('Erika', 'Muster'),
                birthDate: new DateTimeImmutable('2012-07-14'),
            )),
            transactions: TransactionCollection::empty(),
        ),
    );

    expect($rendered->html)
        ->toContain('Vorname', 'Nachname')
        ->toContain('Name', 'Ticket', 'Date of birth', '2012-07-14', 'white-space:nowrap')
        ->not->toContain('First name', 'Last name', 'width:100%');
});
