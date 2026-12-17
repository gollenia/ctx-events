<?php
declare(strict_types=1);

use Contexis\Events\Booking\Application\DTOs\CreateBookingRequest;
use Contexis\Events\Booking\Application\DTOs\CreateBookingResponse;
use Contexis\Events\Booking\Application\DTOs\ExistingBookingNotice;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Booking\Application\DTOs\BookingReferenceSettings;
use Contexis\Events\Booking\Application\Services\AttendeeFactory;
use Contexis\Events\Booking\Application\Services\BookingTokenValidator;
use Contexis\Events\Booking\Domain\Services\CalculateBookingPrice;
use Contexis\Events\Booking\Application\UseCases\CreateBooking;
use Contexis\Events\Booking\Domain\AttendeeRepository;
use Contexis\Events\Booking\Domain\ValueObjects\BookingTokenRecord;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;
use Contexis\Events\Event\Application\Service\CheckTicketAvailibility;
use Contexis\Events\Event\Infrastructure\EventMeta;
use Contexis\Events\Payment\Domain\CouponRepository;
use Contexis\Events\Payment\Domain\Transaction;
use Contexis\Events\Payment\Domain\TransactionRepository;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\Contracts\SessionHashResolver;
use Contexis\Events\Shared\Domain\ValueObjects\Currency;
use Contexis\Events\Shared\Domain\ValueObjects\Price;
use Tests\Support\FakeBookingEmailTrigger;
use Tests\Support\FakeBookingRepository;
use Tests\Support\FakeBookingWriter;
use Tests\Support\FakeBookingReferenceSettingsProvider;
use Tests\Support\FakeCurrentActorProvider;
use Tests\Support\FakeEventFactory;
use Tests\Support\FakeEventRepository;
use Tests\Support\FakeFormRepository;
use Tests\Support\FakePaymentGateway;
use Tests\Support\FakeGatewayRepository;
use Tests\Support\FakeReferenceGenerator;
use Tests\Support\FakeTokenStore;
use Uri\Rfc3986\Uri;

function bookingTestNow(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-03-10 10:00:00');
}

// ---------------------------------------------------------------------------
// Helper: builds a fully-wired CreateBooking use-case
// ---------------------------------------------------------------------------

function makeCreateBookingUseCase(
    FakeEventRepository $eventRepository,
    FakeBookingRepository $bookingRepository,
    FakeTokenStore $tokenStore,
    string $sessionHash = 'test-session-hash',
    ?FakeGatewayRepository $gatewayRepository = null,
    ?FakeBookingEmailTrigger $bookingEmailTrigger = null,
    ?FakeBookingReferenceSettingsProvider $bookingReferenceSettingsProvider = null,
    ?\Contexis\Events\Form\Domain\FormRepository $formRepository = null,
    ?CouponRepository $testCouponRepository = null,
): CreateBooking {
    $sessionHashResolver = Mockery::mock(SessionHashResolver::class);
    $sessionHashResolver->allows('resolve')->andReturn($sessionHash);

    $attendeeRepository = Mockery::mock(AttendeeRepository::class);
    $attendeeRepository->allows('saveAll');
    $attendeeRepository->allows('deleteByBookingId');

    $transactionRepository = Mockery::mock(TransactionRepository::class);
    $transactionRepository->allows('save');
    $transactionRepository->allows('deleteByBookingId');
    $transactionRepository->allows('findByBookingId')->andReturn(\Contexis\Events\Payment\Domain\TransactionCollection::empty());
    $transactionRepository->allows('findByExternalId')->andReturn(null);

    $couponRepository = $testCouponRepository ?? Mockery::mock(CouponRepository::class);
    if ($testCouponRepository === null) {
        $couponRepository->allows('findByCode')->andReturn(null);
    }

    $clock = Mockery::mock(Clock::class);
    $clock->allows('now')->andReturn(bookingTestNow());

    if ($formRepository === null) {
        $formRepository = Mockery::mock(\Contexis\Events\Form\Domain\FormRepository::class);
        $formRepository->allows('find')->andReturnUsing(static function ($id) {
            $forms = \Tests\Support\FakeFormRepository::empty();
            $forms->ensureBookingForm($id);
            return $forms->find($id);
        });
    }

    $bookingEmailTrigger ??= new FakeBookingEmailTrigger();
    $limit = Mockery::mock(\Contexis\Events\Booking\Application\Contracts\BookingReminderLimit::class);
    $limit->allows('claim')->andReturn(true, false);

    return new CreateBooking(
        existingBooking: new \Contexis\Events\Booking\Application\Services\CheckExistingBooking($bookingRepository, $limit),
        bookingRepository: $bookingRepository,
        eventRepository: $eventRepository,
        gatewayRepository: $gatewayRepository ?? FakeGatewayRepository::withActiveGateway(),
        transactionRepository: $transactionRepository,
        referenceGenerator: new FakeReferenceGenerator(),
        bookingWriter: new FakeBookingWriter($bookingRepository, $attendeeRepository),
        bookingReferenceSettingsProvider: $bookingReferenceSettingsProvider ?? new FakeBookingReferenceSettingsProvider(),
        attendeeFactory: new AttendeeFactory(),
        clock: $clock,
        currentActorProvider: new FakeCurrentActorProvider(),
        bookingEmailTrigger: $bookingEmailTrigger,
        checkTicketAvailibility: new CheckTicketAvailibility(),
        calculateBookingPrice: new CalculateBookingPrice(),
        couponRepository: $couponRepository,
        couponEligibility: new \Contexis\Events\Payment\Domain\CouponEligibility(),
        tokenValidator: new BookingTokenValidator($tokenStore, $sessionHashResolver),
        formRepository: $formRepository,
    );
}

// ---------------------------------------------------------------------------
// Helper: valid token for an event
// ---------------------------------------------------------------------------

function tokenFor(int $eventId, string $tokenId = 'valid-token', string $sessionHash = 'test-session-hash'): BookingTokenRecord
{
    return new BookingTokenRecord(
        tokenId: $tokenId,
        eventId: $eventId,
        sessionHash: $sessionHash,
        expiresAt: bookingTestNow()->modify('+1 hour'),
    );
}

// ---------------------------------------------------------------------------
// Helper: minimal attendee payload for a ticket
// ---------------------------------------------------------------------------

function attendeePayload(string $ticketId): array
{
    return [[
        'ticket_id' => $ticketId,
        'metadata' => ['first_name' => 'Max', 'last_name' => 'Muster'],
    ]];
}

// ---------------------------------------------------------------------------
// Helper: minimal registration payload
// ---------------------------------------------------------------------------

function registrationPayload(): array
{
    return [
        'email' => 'max@example.com',
        'first_name' => 'Max',
        'last_name' => 'Muster',
    ];
}

test('booking cannot be created without an available registration form', function (bool $selected) {
    $event = FakeEventFactory::create(905, $selected ? [] : ['_booking_form' => 0]);
    $bookings = FakeBookingRepository::empty();
    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        $bookings,
        FakeTokenStore::withToken(tokenFor($event->id->toInt())),
        formRepository: \Tests\Support\FakeFormRepository::empty(),
    );
    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload('ticket-1'),
        gateway: 'offline',
        consent: true,
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))->toThrow(DomainException::class);
})->with([false, true]);

// ===========================================================================
// Token validation
// ===========================================================================

test('throws when token is null', function () {
    $event = FakeEventFactory::create(1);
    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        FakeTokenStore::empty(),
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload('ticket-abc-0001'),
        gateway: 'offline',
        token: null,
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'Booking token is required.');
});

test('throws when token is not found in store', function () {
    $event = FakeEventFactory::create(2);
    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        FakeTokenStore::empty(), // store is empty – token unknown
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload('ticket-abc-0001'),
        gateway: 'manual',
        token: 'unknown-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'Invalid or expired booking token.');
});

test('throws when token belongs to a different event', function () {
    $event = FakeEventFactory::create(3);

    $wrongEventToken = tokenFor(eventId: 999, tokenId: 'wrong-event-token');
    $tokenStore = FakeTokenStore::withToken($wrongEventToken);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload('ticket-abc-0001'),
        gateway: 'manual',
        token: 'wrong-event-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'Booking token does not match event.');
});

test('requires consent before creating a booking', function () {
    $event = FakeEventFactory::create(900);
    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        FakeTokenStore::withToken(tokenFor($event->id->toInt())),
    );
    $ticketId = $event->tickets?->toArray()[0]?->id->toString() ?? 'ticket-1';

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'offline',
        consent: false,
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'Consent is required.');
});

test('throws when session hash does not match token', function () {
    $event = FakeEventFactory::create(4);

    $token = new BookingTokenRecord(
        tokenId: 'session-mismatch-token',
        eventId: $event->id->toInt(),
        sessionHash: 'stored-session-hash',
        expiresAt: bookingTestNow()->modify('+1 hour'),
    );
    $tokenStore = FakeTokenStore::withToken($token);

    // Use-case is built with a different session hash than the stored one
    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
        sessionHash: 'completely-different-session-hash',
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload('ticket-abc-0001'),
        gateway: 'manual',
        token: 'session-mismatch-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'Session mismatch.');
});

// ===========================================================================
// Event validation
// ===========================================================================

test('throws when event does not exist', function () {
    $event = FakeEventFactory::create(5);

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::empty(), // event not in repository
        FakeBookingRepository::empty(),
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload('ticket-abc-0001'),
        gateway: 'manual',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'Event not found.');
});

test('throws when bookings are disabled for the event', function () {
    $event = FakeEventFactory::create(6, [EventMeta::BOOKING_ENABLED => false]);

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
    );

    $ticketId = 'ticket-disabled-001';
    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'offline',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'Event is not bookable:');
});

test('triggers pending manual emails for offline bookings', function () {
    $event = FakeEventFactory::create(7);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingEmailTrigger = new FakeBookingEmailTrigger();
    $tokenStore = FakeTokenStore::withToken(tokenFor($event->id->toInt()));
    $ticketId = $event->tickets?->toArray()[0]?->id->toString() ?? 'ticket-1';
    $gatewayRepository = FakeGatewayRepository::withGateways([
        new FakePaymentGateway(
            id: 'offline',
            initiatePaymentUsing: static fn(\Contexis\Events\Booking\Domain\Booking $booking): Transaction => Transaction::forBankTransfer(
                bookingId: $booking->id ?? throw new RuntimeException('Booking has no ID'),
                amount: $booking->priceSummary->finalPrice,
                gateway: 'offline',
            ),
        ),
    ]);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        $bookingRepository,
        $tokenStore,
        gatewayRepository: $gatewayRepository,
        bookingEmailTrigger: $bookingEmailTrigger,
    );

    $response = $useCase->execute(new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'offline',
        token: 'valid-token',
    ));

    $calls = $bookingEmailTrigger->calls;
    $bookingId = $bookingRepository->findByReference($response->reference->toString())?->id;

    expect($calls)->toHaveCount(2);
    expect($calls[0]['trigger'] ?? null)->toBe(EmailTrigger::BOOKING_PENDING_MANUAL);
    expect($calls[1]['trigger'] ?? null)->toBe(EmailTrigger::RESPONSIBLE_BOOKING_CREATED);
    expect($bookingId)->not->toBeNull();
    expect($calls[0]['bookingId'] ?? null)->toEqual($bookingId);
    expect($calls[1]['bookingId'] ?? null)->toEqual($bookingId);
});

test('triggers created online emails for paid online bookings', function () {
    $event = FakeEventFactory::create(8);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingEmailTrigger = new FakeBookingEmailTrigger();
    $tokenStore = FakeTokenStore::withToken(tokenFor($event->id->toInt()));
    $ticketId = $event->tickets?->toArray()[0]?->id->toString() ?? 'ticket-1';
    $gatewayRepository = FakeGatewayRepository::withGateways([
        new FakePaymentGateway(
            id: 'mollie',
            initiatePaymentUsing: static fn(\Contexis\Events\Booking\Domain\Booking $booking): Transaction => Transaction::forPaymentService(
                bookingId: $booking->id ?? throw new RuntimeException('Booking has no ID'),
                amount: $booking->priceSummary->finalPrice,
                externalId: 'tr_create_booking',
                checkoutUrl: Uri::parse('https://checkout.example.test/pay'),
                gateway: 'mollie',
                gatewayUrl: Uri::parse('https://gateway.example.test/pay/tr_create_booking'),
            ),
        ),
    ]);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        $bookingRepository,
        $tokenStore,
        gatewayRepository: $gatewayRepository,
        bookingEmailTrigger: $bookingEmailTrigger,
    );

    $response = $useCase->execute(new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'mollie',
        token: 'valid-token',
    ));

    $calls = $bookingEmailTrigger->calls;
    $bookingId = $bookingRepository->findByReference($response->reference->toString())?->id;

    expect($calls)->toHaveCount(2);
    expect($calls[0]['trigger'] ?? null)->toBe(EmailTrigger::BOOKING_CREATED_ONLINE);
    expect($calls[1]['trigger'] ?? null)->toBe(EmailTrigger::RESPONSIBLE_BOOKING_CREATED);
    expect($bookingId)->not->toBeNull();
    expect($calls[0]['bookingId'] ?? null)->toEqual($bookingId);
    expect($calls[1]['bookingId'] ?? null)->toEqual($bookingId);
});

test('throws when booking window has not started yet', function () {
    $event = FakeEventFactory::create(7, [
        EventMeta::BOOKING_START => (bookingTestNow()->modify('+2 weeks'))->format('Y-m-d H:i:s'),
        EventMeta::BOOKING_END   => (bookingTestNow()->modify('+6 weeks'))->format('Y-m-d H:i:s'),
    ]);

    $ticketId = $event->tickets?->toArray()[0]?->id?->toString() ?? 'ticket-1';

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'offline',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'NOT_STARTED');
});

test('throws when booking window has already ended', function () {
    $event = FakeEventFactory::create(8, [
        EventMeta::BOOKING_START => (bookingTestNow()->modify('-3 months'))->format('Y-m-d H:i:s'),
        EventMeta::BOOKING_END   => (bookingTestNow()->modify('-1 month'))->format('Y-m-d H:i:s'),
    ]);

    $ticketId = $event->tickets?->toArray()[0]?->id?->toString() ?? 'ticket-1';

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'manual',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'ENDED');
});

test('throws when event is completely sold out', function () {
    $ticketId = 'ticket-sold-out-01';

    // Capacity of 2, fully booked via cached stats
    $event = FakeEventFactory::create(9, [
        EventMeta::BOOKING_CAPACITY => 2,
        EventMeta::TICKETS => [[
            'ticket_id'          => $ticketId,
            'ticket_name'        => 'Standard',
            'ticket_description' => '',
            'ticket_price'       => 1000,
            'ticket_spaces'      => 2,
            'ticket_max'         => 5,
            'ticket_min'         => 1,
            'ticket_enabled'     => true,
            'ticket_start'       => (bookingTestNow()->modify('-1 month'))->format('Y-m-d H:i:s'),
            'ticket_end'         => (bookingTestNow()->modify('+1 month'))->format('Y-m-d H:i:s'),
            'ticket_order'       => 1,
            'ticket_form'        => 1,
        ]],
    ]);

    $formRepository = FakeFormRepository::empty();
    $bookingRepository = FakeBookingRepository::empty();
    // Seed 2 approved bookings to fill the capacity of 2
    $bookingRepository->seedBookingsForEvent($event, $formRepository, 4);

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        $bookingRepository,
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'manual',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'SOLD_OUT');
});

// ===========================================================================
// Ticket validation
// ===========================================================================

test('throws when specific ticket is sold out', function () {
    $limitedTicketId = 'ticket-limited-001';

    // Two tickets: the limited one (capacity 1) and a regular one (capacity 50).
    // Seeding 1 booking fills only the limited ticket, leaving the regular one
    // available — so the event-level canBookAt() check passes. Only the
    // per-ticket check in CheckTicketAvailibility should reject the request.
    $event = FakeEventFactory::create(10, [
        EventMeta::BOOKING_CAPACITY => 100,
        EventMeta::BOOKING_START => '2026-01-01 00:00:00',
        EventMeta::BOOKING_END => '2027-01-01 00:00:00',
        EventMeta::TICKETS => [
            [
                'ticket_id'          => $limitedTicketId,
                'ticket_name'        => 'Limited',
                'ticket_description' => '',
                'ticket_price'       => 500,
                'ticket_spaces'      => 1, // capacity: 1
                'ticket_max'         => 1,
                'ticket_min'         => 1,
                'ticket_enabled'     => true,
                'ticket_start'       => (bookingTestNow()->modify('-1 month'))->format('Y-m-d H:i:s'),
                'ticket_end'         => (bookingTestNow()->modify('+1 month'))->format('Y-m-d H:i:s'),
                'ticket_order'       => 1,
                'ticket_form'        => 1,
            ],
            [
                'ticket_id'          => 'ticket-regular-001',
                'ticket_name'        => 'Regular',
                'ticket_description' => '',
                'ticket_price'       => 500,
                'ticket_spaces'      => 50,
                'ticket_max'         => 5,
                'ticket_min'         => 1,
                'ticket_enabled'     => true,
                'ticket_start'       => (bookingTestNow()->modify('-1 month'))->format('Y-m-d H:i:s'),
                'ticket_end'         => (bookingTestNow()->modify('+1 month'))->format('Y-m-d H:i:s'),
                'ticket_order'       => 2,
                'ticket_form'        => 1,
            ],
        ],
    ]);

    $formRepository = FakeFormRepository::empty();
    $bookingRepository = FakeBookingRepository::empty();
    // 1 booking → goes to ticket[0] (limited) with PENDING status → booked count = 1 = capacity
    $bookingRepository->seedBookingsForEvent($event, $formRepository, 1);

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        $bookingRepository,
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($limitedTicketId),
        gateway: 'manual',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'free space');
});

test('throws when ticket sales period has not started yet', function () {
    $ticketId = 'ticket-future-sale-01';

    $event = FakeEventFactory::create(11, [
        EventMeta::TICKETS => [[
            'ticket_id'          => $ticketId,
            'ticket_name'        => 'Early Bird',
            'ticket_description' => '',
            'ticket_price'       => 800,
            'ticket_spaces'      => 50,
            'ticket_max'         => 5,
            'ticket_min'         => 1,
            'ticket_enabled'     => true,
            'ticket_start'       => (bookingTestNow()->modify('+1 week'))->format('Y-m-d H:i:s'), // future
            'ticket_end'         => (bookingTestNow()->modify('+2 months'))->format('Y-m-d H:i:s'),
            'ticket_order'       => 1,
            'ticket_form'        => 1,
        ]],
    ]);

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'manual',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class);
});

test('throws when ticket sales period has ended', function () {
    $ticketId = 'ticket-expired-sale-01';

    $event = FakeEventFactory::create(12, [
        EventMeta::TICKETS => [[
            'ticket_id'          => $ticketId,
            'ticket_name'        => 'Early Bird',
            'ticket_description' => '',
            'ticket_price'       => 800,
            'ticket_spaces'      => 50,
            'ticket_max'         => 5,
            'ticket_min'         => 1,
            'ticket_enabled'     => true,
            'ticket_start'       => '2025-12-01 00:00:00',
            'ticket_end'         => '2026-03-09 23:59:59',
            'ticket_order'       => 1,
            'ticket_form'        => 1,
        ]],
    ]);

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'manual',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'currently not available');
});

test('throws when an unknown ticket id is submitted', function () {
    $event = FakeEventFactory::create(13);

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload('ticket-does-not-exist'),
        gateway: 'manual',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'Ticket not found');
});

// ===========================================================================
// Payment validation
// ===========================================================================

test('throws when payment gateway is not found for a paid booking', function () {
    $ticketId = 'ticket-paid-001';

    $event = FakeEventFactory::create(14, [
        EventMeta::TICKETS => [[
            'ticket_id'          => $ticketId,
            'ticket_name'        => 'Paid Ticket',
            'ticket_description' => '',
            'ticket_price'       => 2000, // non-free
            'ticket_spaces'      => 50,
            'ticket_max'         => 5,
            'ticket_min'         => 1,
            'ticket_enabled'     => true,
            'ticket_start'       => (bookingTestNow()->modify('-1 month'))->format('Y-m-d H:i:s'),
            'ticket_end'         => (bookingTestNow()->modify('+1 month'))->format('Y-m-d H:i:s'),
            'ticket_order'       => 1,
            'ticket_form'        => 1,
        ]],
    ]);

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
        gatewayRepository: FakeGatewayRepository::empty(), // no gateway configured
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'stripe',
        token: 'valid-token',
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'Payment gateway not found');
});

test('throws when donation is submitted but event does not accept donations', function () {
    $ticketId = 'ticket-free-001';

    $event = FakeEventFactory::create(15, [
        EventMeta::DONATION_ENABLED => false,
        EventMeta::TICKETS => [[
            'ticket_id'          => $ticketId,
            'ticket_name'        => 'Free Ticket',
            'ticket_description' => '',
            'ticket_price'       => 0,
            'ticket_spaces'      => 50,
            'ticket_max'         => 5,
            'ticket_min'         => 1,
            'ticket_enabled'     => true,
            'ticket_start'       => (bookingTestNow()->modify('-1 month'))->format('Y-m-d H:i:s'),
            'ticket_end'         => (bookingTestNow()->modify('+1 month'))->format('Y-m-d H:i:s'),
            'ticket_order'       => 1,
            'ticket_form'        => 1,
        ]],
    ]);

    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'manual',
        token: 'valid-token',
        donationAmount: 500,
    );

    expect(fn () => $useCase->execute($request))
        ->toThrow(\DomainException::class, 'does not accept donations');
});

test('uses booking reference prefix and suffix from settings provider', function () {
    $event = FakeEventFactory::create(16, [
        EventMeta::TICKETS => [[
            'ticket_id'          => 'ticket-prefix-001',
            'ticket_name'        => 'Free Ticket',
            'ticket_description' => '',
            'ticket_price'       => 0,
            'ticket_spaces'      => 50,
            'ticket_max'         => 5,
            'ticket_min'         => 1,
            'ticket_enabled'     => true,
            'ticket_start'       => (bookingTestNow()->modify('-1 month'))->format('Y-m-d H:i:s'),
            'ticket_end'         => (bookingTestNow()->modify('+1 month'))->format('Y-m-d H:i:s'),
            'ticket_order'       => 1,
            'ticket_form'        => 1,
        ]],
    ]);
    $token = tokenFor($event->id->toInt());
    $tokenStore = FakeTokenStore::withToken($token);
    $ticketId = $event->tickets?->first()?->id->toString() ?? 'ticket-missing';

    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event),
        FakeBookingRepository::empty(),
        $tokenStore,
        bookingReferenceSettingsProvider: new FakeBookingReferenceSettingsProvider(
            new BookingReferenceSettings(prefix: 'TEEN-', suffix: '-AT'),
        ),
    );

    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($ticketId),
        gateway: 'manual',
        token: 'valid-token',
    );

    $response = $useCase->execute($request);

    expect($response->reference->toString())->toStartWith('TEEN-')
        ->and($response->reference->toString())->toEndWith('-AT');
});

function testBookingCoupon(
    bool $global = true,
    ?DateTimeImmutable $starts = null,
    ?DateTimeImmutable $ends = null,
    ?int $limit = null,
    ?int $used = null,
    \Contexis\Events\Shared\Domain\ValueObjects\Status $status = \Contexis\Events\Shared\Domain\ValueObjects\Status::Published,
    int $value = 100,
): \Contexis\Events\Payment\Domain\Coupon {
    return new \Contexis\Events\Payment\Domain\Coupon(
        id: new \Contexis\Events\Payment\Domain\CouponId(44),
        status: $status,
        code: new \Contexis\Events\Payment\Domain\CouponCode('TESTCODE'),
        name: 'Test',
        discountType: \Contexis\Events\Payment\Domain\DiscountType::PERCENTAGE,
        value: $value,
        validFrom: $starts,
        expiresAt: $ends,
        usageLimit: $limit,
        usageCount: $used,
        description: null,
        isGlobal: $global,
    );
}

function eventWithCouponSettings(int $id, bool $enabled, array $allowedIds): \Contexis\Events\Event\Domain\Event
{
    $event = FakeEventFactory::create($id);
    return $event->withBookings(
        bookingPolicy: $event->bookingPolicy,
        tickets: $event->tickets,
        currency: $event->currency,
        forms: $event->forms,
        eventCoupons: new \Contexis\Events\Event\Domain\ValueObjects\EventCoupons($enabled, $allowedIds),
        overallCapacity: $event->overallCapacity,
        donationEnabled: $event->donationEnabled,
    );
}

test('booking and preflight reject the same invalid coupons', function (?\Contexis\Events\Payment\Domain\Coupon $coupon, bool $enabled, array $allowedIds) {
    $event = eventWithCouponSettings(1001, $enabled, $allowedIds);
    $bookings = FakeBookingRepository::empty();
    $repository = Mockery::mock(CouponRepository::class);
    $repository->allows('findByCode')->with('TESTCODE')->andReturn($coupon);
    $events = FakeEventRepository::one($event);
    $useCase = makeCreateBookingUseCase($events, $bookings, FakeTokenStore::withToken(tokenFor($event->id->toInt())), testCouponRepository: $repository);
    $request = new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($event->tickets->getTicketIds()[0]),
        gateway: 'fake',
        token: 'valid-token',
        couponCode: 'TESTCODE',
    );
    $clock = Mockery::mock(Clock::class);
    $clock->allows('now')->andReturn(bookingTestNow());
    $preflight = new \Contexis\Events\Payment\Application\UseCases\ValidateCoupon($repository, $events, $clock, new \Contexis\Events\Payment\Domain\CouponEligibility());

    expect(fn () => $preflight->execute('TESTCODE', $event->id, 1500, 'EUR'))->toThrow(DomainException::class)
        ->and(fn () => $useCase->execute($request))->toThrow(DomainException::class)
        ->and($bookings->findByEventId($event->id)->count())->toBe(0);
})->with([
    'unknown code' => [null, true, []],
    'event does not accept coupons' => [testBookingCoupon(), false, []],
    'coupon not assigned to event' => [testBookingCoupon(global: false), true, []],
    'expired coupon' => [testBookingCoupon(ends: new DateTimeImmutable('2026-03-09')), true, []],
    'not started coupon' => [testBookingCoupon(starts: new DateTimeImmutable('2026-03-11')), true, []],
    'exhausted coupon' => [testBookingCoupon(limit: 3, used: 3), true, []],
    'inactive coupon' => [testBookingCoupon(status: \Contexis\Events\Shared\Domain\ValueObjects\Status::Draft), true, []],
]);

test('booking records a valid global or event-specific coupon', function (bool $global, array $allowedIds) {
    $event = eventWithCouponSettings(1002, true, $allowedIds);
    $bookings = FakeBookingRepository::empty();
    $coupon = testBookingCoupon(global: $global);
    $repository = Mockery::mock(CouponRepository::class);
    $repository->allows('findByCode')->with('TESTCODE')->andReturn($coupon);
    $useCase = makeCreateBookingUseCase(FakeEventRepository::one($event), $bookings, FakeTokenStore::withToken(tokenFor($event->id->toInt())), testCouponRepository: $repository);
    $result = $useCase->execute(new CreateBookingRequest(
        eventId: $event->id,
        registration: registrationPayload(),
        attendees: attendeePayload($event->tickets->getTicketIds()[0]),
        gateway: 'fake',
        token: 'valid-token',
        couponCode: 'TESTCODE',
    ));
    $booking = $bookings->findByReference($result->reference->toString());
    expect($booking->coupon?->id->toInt())->toBe(44)
        ->and($booking->priceSummary->finalPrice->toInt())->toBe(0);
})->with([
    'global' => [true, []],
    'assigned' => [false, [44]],
]);

test('automatic approval requires the event option, free tickets and no outstanding payment', function (
    bool $enabled, int $ticketPrice, bool $coupon, int $donation, bool $expectedApproval,
): void {
    $ticketId = 'auto-approval-ticket';
    $event = FakeEventFactory::create(1100, [
        EventMeta::AUTO_APPROVE_FREE_BOOKINGS => $enabled,
        EventMeta::DONATION_ENABLED => true,
        EventMeta::TICKETS => [[
            'ticket_id' => $ticketId, 'ticket_name' => 'Ticket', 'ticket_price' => $ticketPrice,
            'ticket_spaces' => 20, 'ticket_enabled' => true,
            'ticket_start' => '2026-03-01 10:00:00', 'ticket_end' => '2026-03-20 10:00:00',
        ]],
    ]);
    $coupons = Mockery::mock(CouponRepository::class);
    $coupons->allows('findByCode')->andReturn(testBookingCoupon());
    $gateway = new FakePaymentGateway(
        id: 'offline',
        initiatePaymentUsing: static fn (\Contexis\Events\Booking\Domain\Booking $booking): Transaction => Transaction::forBankTransfer(
            $booking->id, $booking->priceSummary->finalPrice, 'offline',
        ),
    );
    $bookings = FakeBookingRepository::empty();
    $emails = new FakeBookingEmailTrigger();
    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event), $bookings, FakeTokenStore::withToken(tokenFor($event->id->toInt())),
        gatewayRepository: FakeGatewayRepository::withGateways([$gateway]), bookingEmailTrigger: $emails, testCouponRepository: $coupons,
    );
    $result = $useCase->execute(new CreateBookingRequest(
        eventId: $event->id, registration: registrationPayload(), attendees: attendeePayload($ticketId),
        gateway: 'offline', token: 'valid-token', couponCode: $coupon ? 'TESTCODE' : null, donationAmount: $donation,
    ));
    $booking = $bookings->findByReference($result->reference->toString());
    expect($booking->status)->toBe($expectedApproval
        ? \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus::APPROVED
        : \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus::PENDING)
        ->and($booking->priceSummary->donationAmount->toInt())->toBe($donation)
        ->and($emails->calls[0]['trigger'])->toBe($expectedApproval ? EmailTrigger::BOOKING_CONFIRMED_MANUAL : EmailTrigger::BOOKING_PENDING_MANUAL)
        ->and($emails->calls[1]['trigger'])->toBe(EmailTrigger::RESPONSIBLE_BOOKING_CREATED);
    if ($expectedApproval) {
        expect(array_map(static fn ($entry) => $entry->eventType, $booking->logEntries->toArray()))
            ->toContain(\Contexis\Events\Booking\Domain\Enums\BookingLogEvent::Approved);
    }
})->with([
    'enabled and free' => [true, 0, false, 0, true],
    'disabled and free' => [false, 0, false, 0, false],
    'coupon reduces paid ticket to zero' => [true, 1500, true, 0, false],
    'free ticket with unpaid donation' => [true, 0, false, 500, false],
    'paid ticket' => [true, 1500, false, 0, false],
]);

test('a fixed coupon cannot reduce a donation, including with free tickets', function (int $ticketAmount): void {
    $currency = Currency::fromCode('EUR');
    $ticketId = \Contexis\Events\Event\Domain\ValueObjects\TicketId::from('test');
    $attendees = \Contexis\Events\Booking\Domain\AttendeeCollection::from(new \Contexis\Events\Booking\Domain\Attendee(
        $ticketId, Price::from($ticketAmount, $currency), null,
    ));
    $coupon = new \Contexis\Events\Payment\Domain\Coupon(
        id: new \Contexis\Events\Payment\Domain\CouponId(44),
        status: \Contexis\Events\Shared\Domain\ValueObjects\Status::Published,
        code: new \Contexis\Events\Payment\Domain\CouponCode('FIXED'),
        name: 'Fixed', discountType: \Contexis\Events\Payment\Domain\DiscountType::FIXED,
        value: 5000, validFrom: null, expiresAt: null, usageLimit: null, usageCount: null,
        description: null, isGlobal: true,
    );
    $summary = (new CalculateBookingPrice())->perform(
        \Contexis\Events\Event\Domain\TicketCollection::empty(), $coupon, $attendees,
        Price::from(500, $currency), $currency,
    );
    expect($summary->discountAmount->toInt())->toBe($ticketAmount)
        ->and($summary->finalPrice->toInt())->toBe(500);
})->with([0, 1000]);

test('discounted Mollie-style payments preserve both coupon and payment reservation', function (): void {
    $event = FakeEventFactory::create(1210);
    $bookings = FakeBookingRepository::empty();
    $coupon = testBookingCoupon(value: 50);
    $coupons = Mockery::mock(CouponRepository::class);
    $coupons->allows('findByCode')->with('TESTCODE')->andReturn($coupon);
    $gateway = Mockery::mock(\Contexis\Events\Payment\Domain\PaymentGateway::class, \Contexis\Events\Payment\Domain\ReservesBookingCapacity::class);
    $gateway->allows('getId')->andReturn('reserved');
    $gateway->allows('reservationMinutes')->andReturn(30);
    $gateway->expects('initiateReservedPayment')->once()->andReturnUsing(
        static function ($booking, $amount, $attempt): Transaction {
            expect($booking->paymentReservationEndsAt->format('Y-m-d H:i:s'))->toBe('2026-03-10 10:30:00')
                ->and($booking->coupon?->id->toInt())->toBe(44)
                ->and($attempt)->toBe(0);
            return Transaction::forPaymentService($booking->id, $amount, 'payment-test',
                Uri::parse('https://example.test/checkout'), 'reserved', Uri::parse('https://example.test/payment'));
        },
    );
    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event), $bookings, FakeTokenStore::withToken(tokenFor($event->id->toInt())),
        gatewayRepository: FakeGatewayRepository::withGateways([$gateway]), testCouponRepository: $coupons,
    );
    $result = $useCase->execute(new CreateBookingRequest(
        eventId: $event->id, registration: registrationPayload(), attendees: attendeePayload($event->tickets->getTicketIds()[0]),
        gateway: 'reserved', token: 'valid-token', couponCode: 'TESTCODE',
    ));
    $booking = $bookings->findByReference($result->reference->toString());
    expect($booking->coupon?->id->toInt())->toBe(44)
        ->and($booking->paymentReservationEndsAt->format('Y-m-d H:i:s'))->toBe('2026-03-10 10:30:00')
        ->and($booking->paymentAttemptInProgress)->toBeNull()
        ->and($booking->priceSummary->finalPrice->toInt())->toBe(750);
});

test('checks existing participants before starting another checkout', function (
    string $scenario,
    BookingStatus $status,
    ?ExistingBookingNotice $expected,
    ?EmailTrigger $reminder,
): void {
    $event = FakeEventFactory::create(1211, [
        EventMeta::ATTENDEE_FORM => $scenario === 'without form' ? 0 : 51,
        EventMeta::BOOKING_CAPACITY => $scenario === 'last place' ? 1 : 10,
    ]);
    $bookings = FakeBookingRepository::empty();
    $emails = new FakeBookingEmailTrigger();
    $tokens = FakeTokenStore::empty();
    $gateway = Mockery::mock(\Contexis\Events\Payment\Domain\PaymentGateway::class, \Contexis\Events\Payment\Domain\ReservesBookingCapacity::class);
    $gateway->allows('getId')->andReturn('mollie');
    $gateway->allows('reservationMinutes')->andReturn(60);
    $gateway->shouldReceive('initiateReservedPayment')->times($expected === null ? 2 : 1)
        ->andReturnUsing(static fn ($booking, $amount) => Transaction::forPaymentService(
            $booking->id, $amount, 'tr_' . $booking->id, Uri::parse('https://example.test/checkout'),
            'mollie', Uri::parse('https://example.test/payment'),
        ));
    $useCase = makeCreateBookingUseCase(
        FakeEventRepository::one($event), $bookings, $tokens,
        gatewayRepository: FakeGatewayRepository::withGateways([$gateway]), bookingEmailTrigger: $emails,
    );
    $submit = static function (array $attendees, string $address) use ($event, $tokens, $useCase) {
        $tokens->save(tokenFor($event->id->toInt()));
        return $useCase->execute(new CreateBookingRequest(
            eventId: $event->id, registration: [...registrationPayload(), 'email' => $address],
            attendees: $attendees, gateway: 'mollie', token: 'valid-token',
        ));
    };
    $child = attendeePayload($event->tickets->getTicketIds()[0])[0];
    $child['metadata']['birth_date'] = '2017-01-02';
    $sibling = $child;
    $sibling['metadata']['first_name'] = 'Lea';
    $first = $submit($scenario === 'reordered' ? [$child, $sibling] : [$child], 'parent@example.org');
    $original = $bookings->findByReference($first->reference->toString());
    $bookings->update($original->withBookingStatus($status));
    $emails->calls = [];

    $child['metadata']['first_name'] = '  mAX ';
    if ($scenario === 'different birthday') {
        $child['metadata']['birth_date'] = '2016-01-02';
    }
    $requested = match ($scenario) {
        'sibling' => [$sibling],
        'overlap', 'reordered' => [$sibling, $child],
        default => [$child],
    };
    $result = $submit($requested, $scenario === 'different email' ? 'other@example.org' : 'PARENT@example.org');
    if ($expected === null) {
        expect($result)->toBeInstanceOf(CreateBookingResponse::class)
            ->and($bookings->findByEventId($event->id))->toHaveCount(2);
        return;
    }

    expect($result)->toBe($expected)
        ->and($bookings->findByEventId($event->id))->toHaveCount(1)
        ->and($bookings->find($original->id)->status)->toBe($status);
    if ($reminder === null) {
        expect($emails->calls)->toBeEmpty();
        return;
    }
    expect($submit($requested, 'parent@example.org'))->toBe($expected)
        ->and($emails->calls)->toHaveCount(1)
        ->and($emails->lastCall()['trigger'])->toBe($reminder)
        ->and($emails->lastCall()['bookingId'])->toEqual($original->id);
})->with([
    ['last place', BookingStatus::PENDING, ExistingBookingNotice::CHECK_EMAIL, EmailTrigger::BOOKING_PAYMENT_LINK],
    ['confirmed', BookingStatus::APPROVED, ExistingBookingNotice::CHECK_EMAIL, EmailTrigger::BOOKING_CONFIRMED_ONLINE],
    ['reordered', BookingStatus::PENDING, ExistingBookingNotice::CHECK_EMAIL, EmailTrigger::BOOKING_PAYMENT_LINK],
    ['overlap', BookingStatus::PENDING, ExistingBookingNotice::OVERLAP, null],
    ['sibling', BookingStatus::PENDING, null, null],
    ['different birthday', BookingStatus::PENDING, null, null],
    ['different email', BookingStatus::PENDING, null, null],
    ['without form', BookingStatus::PENDING, null, null],
    ['cancelled', BookingStatus::CANCELED, null, null],
    ['expired', BookingStatus::EXPIRED, null, null],
]);

test('recognizes repeat offline and free registrations across sessions', function (
    int $price, BookingStatus $status, EmailTrigger $expected,
): void {
    $event = FakeEventFactory::create(1212, [
        EventMeta::TICKETS => [[
            'ticket_id' => 'standard', 'ticket_name' => 'Standard', 'ticket_price' => $price,
            'ticket_spaces' => 10, 'ticket_enabled' => true,
            'ticket_start' => '2026-03-01 10:00:00', 'ticket_end' => '2026-03-20 10:00:00',
        ]],
    ]);
    $gateway = new FakePaymentGateway(
        id: 'offline',
        initiatePaymentUsing: static fn ($booking): Transaction => Transaction::forBankTransfer(
            $booking->id, $booking->priceSummary->finalPrice, 'offline',
        ),
    );
    $bookings = FakeBookingRepository::empty();
    $emails = new FakeBookingEmailTrigger();
    $submit = static function (string $session) use ($event, $bookings, $emails, $gateway) {
        $tokens = FakeTokenStore::withToken(tokenFor($event->id->toInt(), $session, $session));
        $useCase = makeCreateBookingUseCase(
            FakeEventRepository::one($event), $bookings, $tokens, $session,
            FakeGatewayRepository::withGateways([$gateway]), $emails,
        );
        return $useCase->execute(new CreateBookingRequest(
            eventId: $event->id, registration: registrationPayload(), attendees: attendeePayload('standard'),
            gateway: 'offline', token: $session,
        ));
    };
    $first = $submit('desktop');
    $original = $bookings->findByReference($first->reference->toString());
    $bookings->update($original->withBookingStatus($status));
    $emails->calls = [];

    expect($submit('phone'))->toBe(ExistingBookingNotice::CHECK_EMAIL)
        ->and($bookings->findByEventId($event->id))->toHaveCount(1)
        ->and($emails->calls)->toHaveCount(1)
        ->and($emails->lastCall()['trigger'])->toBe($expected);
})->with([
    [1500, BookingStatus::PENDING, EmailTrigger::BOOKING_PENDING_MANUAL],
    [1500, BookingStatus::APPROVED, EmailTrigger::BOOKING_CONFIRMED_MANUAL],
    [0, BookingStatus::PENDING, EmailTrigger::BOOKING_PENDING_MANUAL],
    [0, BookingStatus::APPROVED, EmailTrigger::BOOKING_CONFIRMED_MANUAL],
]);
