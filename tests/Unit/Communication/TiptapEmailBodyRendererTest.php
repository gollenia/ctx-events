<?php

declare(strict_types=1);

use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Domain\Attendee;
use Contexis\Events\Booking\Domain\ValueObjects\PriceSummary;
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
use Contexis\Events\Shared\Domain\ValueObjects\Address;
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

test('renders the location display configured in the mail editor', function (array $attrs, bool $hasAddress, string $expected) {
    $event = FakeEventFactory::create(703);
    $renderer = new TiptapEmailBodyRenderer(new TiptapDocumentRenderer(), new EmailTemplateTokenReplacer());
    $rendered = $renderer->render(
        json_encode([
            'type' => 'doc',
            'content' => [[
                'type' => 'paragraph',
                'content' => [[
                    'type' => 'mailToken',
                    'attrs' => ['token' => '{{event.location}}', ...$attrs],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR),
        new TriggeredEmailContext(
            booking: FakeMailBookingFactory::create($event->id),
            event: $event,
            attendees: AttendeeCollection::empty(),
            transactions: TransactionCollection::empty(),
            eventLocationName: 'Haus & Hof',
            eventLocationAddress: $hasAddress
                ? new Address('Hauptstraße 1', 'Wien', 'Eingang <A>', null, '1010', 'Österreich')
                : null,
        ),
    );

    expect($rendered->content)->toBe('<p>' . $expected . '</p>');
})->with([
    'existing token' => [[], true, 'Haus &amp; Hof'],
    'full address' => [['includeAddress' => true], true, 'Haus &amp; Hof<br>Hauptstraße 1<br>Eingang &lt;A&gt;<br>1010 Wien<br>Österreich'],
    'address missing' => [['includeAddress' => true], false, 'Haus &amp; Hof'],
]);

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
    $event = FakeEventFactory::create(706, ['_booking_form' => 706, '_attendee_form' => 707]);
    $booking = FakeMailBookingFactory::create($event->id);
    $ticket = $event->tickets->toArray()[0];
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
                ticketId: $ticket->id,
                ticketPrice: $ticket->price->withAmount(4500),
                name: PersonName::from('Erika', 'Muster'),
                birthDate: new DateTimeImmutable('2012-07-14'),
            )),
            transactions: TransactionCollection::empty(),
        ),
    );

    expect($rendered->html)
        ->toContain('Vorname', 'Nachname')
        ->toContain('white-space:nowrap')
        ->not->toContain('First name', 'Last name', 'width:100%');

    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $rendered->html);
    $xpath = new DOMXPath($document);
    $contents = static fn (string $query): array => array_map(
        static fn (DOMNode $cell): string => $cell->textContent,
        iterator_to_array($xpath->query($query)),
    );

    expect($contents('//thead/tr/th'))->toBe(['Ticket type', 'Name', 'Date of birth', 'Price']);
    expect($contents('//table[thead]/tbody/tr/td'))->toBe([$ticket->name, 'Erika Muster', '2012-07-14', '45.00 EUR']);
    expect($contents('//tfoot/tr/th'))->toBe(['Total', '50.00 EUR']);
});

test('summarizes booked tickets by unit price when there is no attendee form', function () {
    $event = FakeEventFactory::create(707, ['_attendee_form' => 0]);
    $ticket = $event->tickets->toArray()[0];
    $unitPrice = $ticket->price->withAmount(1500);
    $regularAttendee = new Attendee($ticket->id, $unitPrice, PersonName::from('Erika', 'Muster'));
    $otherAttendee = new Attendee($ticket->id, $unitPrice->withAmount(1200), null);
    $attendees = AttendeeCollection::from($regularAttendee, $regularAttendee, $otherAttendee);
    $booking = FakeMailBookingFactory::create($event->id)->withPriceSummary(PriceSummary::fromValues(
        bookingPrice: $attendees->totalPrice(),
        donationAmount: $unitPrice->withAmount(200),
        discountAmount: $unitPrice->withAmount(500),
    ));

    $rendered = (new TiptapDocumentRenderer())->render(
        '{"type":"doc","content":[{"type":"attendeeTable"}]}',
        new TriggeredEmailContext(
            booking: $booking,
            event: $event,
            attendees: $attendees,
            transactions: TransactionCollection::empty(),
        ),
    );

    expect($rendered->html)
        ->toContain('Ticket', 'Quantity', 'Unit price', 'Total price', '>2</td>', '>1</td>', '15.00 EUR', '30.00 EUR', '12.00 EUR')
        ->toContain('<tfoot>', 'colspan="3"', '39.00 EUR')
        ->not->toContain('Erika Muster', 'Date of birth');
});

test('the ticket-added template distinguishes the booking total from the remaining amount', function () {
    $event = FakeEventFactory::create(708);
    $booking = FakeMailBookingFactory::create($event->id);
    $paid = \Contexis\Events\Payment\Domain\Transaction::forBankTransfer(
        \Contexis\Events\Booking\Domain\ValueObjects\BookingId::from(1),
        $booking->priceSummary->finalPrice->withAmount(2000),
        'offline',
    )->complete();
    $preset = (new \Contexis\Events\Communication\Infrastructure\DefaultEmailTemplatePresetProvider())
        ->find(\Contexis\Events\Communication\Domain\Enums\EmailTemplateKey::TICKET_ADDED);

    expect($preset->definition->target)->toBe(\Contexis\Events\Communication\Domain\Enums\EmailTarget::CUSTOMER);
    $rendered = (new TiptapEmailBodyRenderer(new TiptapDocumentRenderer(), new EmailTemplateTokenReplacer()))->render(
        $preset->definition->body,
        new TriggeredEmailContext(
            booking: $booking,
            event: $event,
            attendees: AttendeeCollection::empty(),
            transactions: TransactionCollection::from($paid),
        ),
    );

    expect($rendered->content)->toContain('New booking total: 50.00 EUR', 'Amount still due: 30.00 EUR');
});

test('the ticket cancellation table labels a positive cancellation fee only when supplied', function (
    int $attendeeForm,
    ?int $feeCents,
) {
    $event = FakeEventFactory::create(709, ['_attendee_form' => $attendeeForm]);
    $ticket = $event->tickets->first();
    $booking = FakeMailBookingFactory::create($event->id);
    $fee = $feeCents === null ? null : $ticket->price->withAmount($feeCents);
    $attendee = (new Attendee($ticket->id, $ticket->price, PersonName::from('Erika', 'Muster')))
        ->cancel($ticket->price->withAmount(600));
    $preset = (new \Contexis\Events\Communication\Infrastructure\DefaultEmailTemplatePresetProvider())
        ->find(\Contexis\Events\Communication\Domain\Enums\EmailTemplateKey::TICKET_CANCELLED);

    $rendered = (new TiptapEmailBodyRenderer(new TiptapDocumentRenderer(), new EmailTemplateTokenReplacer()))->render(
        $preset->definition->body,
        new TriggeredEmailContext(
            booking: $booking,
            event: $event,
            attendees: AttendeeCollection::from($attendee),
            transactions: TransactionCollection::empty(),
            cancellationFee: $fee,
        ),
    );
    $document = \Dom\HTMLDocument::createFromString('<!doctype html><html><body>' . $rendered->content . '</body></html>', LIBXML_NOERROR, 'UTF-8');
    expect($document->querySelector('table'))->not->toBeNull();
    $footer = $document->querySelector('tfoot')->textContent;
    if ($feeCents === 600) {
        expect($footer)->toContain('Cancellation fee (included in total)', '6.00 EUR');
    } else {
        expect($footer)->not->toContain('Cancellation fee');
    }
    expect($footer)->toContain('50.00 EUR');
})->with([[0, 600], [0, 0], [0, null], [12, 600], [12, 0], [12, null]]);
