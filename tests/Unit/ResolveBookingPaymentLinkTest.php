<?php

declare(strict_types=1);

use Contexis\Events\Booking\Application\UseCases\ResolveBookingPaymentLink;
use Contexis\Events\Booking\Application\UseCases\SendBookingPaymentLink;
use Contexis\Events\Booking\Domain\AttendeeCollection;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\ValueObjects\BookingReference;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Booking\Domain\ValueObjects\PriceSummary;
use Contexis\Events\Booking\Domain\ValueObjects\RegistrationData;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Payment\Domain\Enums\TransactionStatus;
use Contexis\Events\Payment\Domain\Transaction;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\ValueObjects\Currency;
use Contexis\Events\Shared\Domain\ValueObjects\Email;
use Contexis\Events\Shared\Domain\ValueObjects\PersonName;
use Contexis\Events\Shared\Domain\ValueObjects\Price;
use Tests\Support\FakeBookingRepository;
use Tests\Support\FakeBookingEmailTrigger;
use Tests\Support\FakeGatewayRepository;
use Tests\Support\FakePaymentGateway;
use Tests\Support\FakeTransactionRepository;
use Uri\Rfc3986\Uri;

function makeResolvePaymentLinkClock(string $now = '2026-03-18 12:00:00'): Clock
{
    $clock = Mockery::mock(Clock::class);
    $clock->allows('now')->andReturn(new DateTimeImmutable($now));

    return $clock;
}

function makePaidOnlineBooking(?AttendeeCollection $attendees = null, string $reference = 'BOOK-3001'): Booking
{
    return new Booking(
        reference: BookingReference::fromString($reference),
        email: new Email('link@example.test'),
        name: PersonName::from('Erika', 'Muster'),
        priceSummary: PriceSummary::fromValues(
            bookingPrice: Price::from(5000, Currency::fromCode('EUR')),
            donationAmount: Price::from(0, Currency::fromCode('EUR')),
            discountAmount: Price::from(0, Currency::fromCode('EUR'))
        ),
        bookingTime: new DateTimeImmutable('2026-03-18 10:00:00'),
        status: BookingStatus::PENDING,
        registration: new RegistrationData([
            'email' => 'link@example.test',
            'first_name' => 'Erika',
            'last_name' => 'Muster',
        ]),
        attendees: $attendees ?? AttendeeCollection::empty(),
        gateway: 'mollie',
        coupon: null,
        transactions: null,
        eventId: EventId::from(2),
    );
}

test('reuses latest pending online transaction when it is still valid', function () {
    $bookingRepository = FakeBookingRepository::empty();
    $booking = makePaidOnlineBooking();
    $bookingId = $bookingRepository->save($booking);
    $booking = $booking->withId($bookingId);

    $existing = Transaction::forPaymentService(
        bookingId: $bookingId,
        amount: Price::from(5000, Currency::fromCode('EUR')),
        externalId: 'tr_reuse_me',
        checkoutUrl: Uri::parse('https://checkout.example.test/reuse'),
        gateway: 'mollie',
        gatewayUrl: Uri::parse('https://gateway.example.test/pay/tr_reuse_me'),
        expiresAt: new DateTimeImmutable('2026-03-20 12:00:00'),
    )->withCreatedAt(new DateTimeImmutable('2026-03-18 11:00:00'));

    $transactionRepository = FakeTransactionRepository::withTransactions($existing);
    $gateway = new FakePaymentGateway(
        id: 'mollie',
        verifyPaymentUsing: static fn(Transaction $transaction): Transaction => $transaction,
        initiatePaymentUsing: static fn() => throw new RuntimeException('Should not create a new transaction'),
    );

    $useCase = new ResolveBookingPaymentLink(
        bookingRepository: $bookingRepository,
        transactionRepository: $transactionRepository,
        gatewayRepository: FakeGatewayRepository::withGateways([$gateway]),
        clock: makeResolvePaymentLinkClock(),
    );

    $resolved = $useCase->execute($booking->reference->toString());

    expect($resolved->externalId)->toBe('tr_reuse_me')
        ->and($resolved->checkoutUrl?->toString())->toBe('https://checkout.example.test/reuse');
});

test('only starts a new checkout after Mollie confirms that the previous one expired', function (bool $confirmedExpired) {
    $bookingRepository = FakeBookingRepository::empty();
    $booking = makePaidOnlineBooking();
    $bookingId = $bookingRepository->save($booking);
    $booking = $booking->withId($bookingId);

    $expired = Transaction::forPaymentService(
        bookingId: $bookingId,
        amount: Price::from(5000, Currency::fromCode('EUR')),
        externalId: 'tr_old_expired',
        checkoutUrl: Uri::parse('https://checkout.example.test/expired'),
        gateway: 'mollie',
        gatewayUrl: Uri::parse('https://gateway.example.test/pay/tr_old_expired'),
        expiresAt: new DateTimeImmutable('2026-03-17 12:00:00'),
    )->withCreatedAt(new DateTimeImmutable('2026-03-17 10:00:00'));

    $transactionRepository = FakeTransactionRepository::withTransactions($expired);
    $newTransaction = Transaction::forPaymentService(
        bookingId: $bookingId,
        amount: Price::from(5000, Currency::fromCode('EUR')),
        externalId: 'tr_new_payment',
        checkoutUrl: Uri::parse('https://checkout.example.test/new'),
        gateway: 'mollie',
        gatewayUrl: Uri::parse('https://gateway.example.test/pay/tr_new_payment'),
        expiresAt: new DateTimeImmutable('2026-03-21 12:00:00'),
    )->withCreatedAt(new DateTimeImmutable('2026-03-18 12:00:00'));

    $gateway = new FakePaymentGateway(
        id: 'mollie',
        verifyPaymentUsing: static fn(Transaction $transaction): Transaction =>
            $confirmedExpired ? $transaction->expire() : $transaction,
        initiatePaymentUsing: static fn(Booking $resolvedBooking): Transaction => $newTransaction,
    );

    $useCase = new ResolveBookingPaymentLink(
        bookingRepository: $bookingRepository,
        transactionRepository: $transactionRepository,
        gatewayRepository: FakeGatewayRepository::withGateways([$gateway]),
        clock: makeResolvePaymentLinkClock(),
    );

    if (!$confirmedExpired) {
        expect(fn () => $useCase->execute($booking->reference->toString()))
            ->toThrow(DomainException::class, 'The previous payment is still being processed.');
        expect($transactionRepository->findByExternalId('tr_new_payment'))->toBeNull();
        return;
    }

    $resolved = $useCase->execute($booking->reference->toString());

    expect($transactionRepository->findByExternalId('tr_old_expired')?->status)->toBe(TransactionStatus::EXPIRED)
        ->and($resolved->externalId)->toBe('tr_new_payment')
        ->and($transactionRepository->findByExternalId('tr_new_payment'))->not->toBeNull();
})->with([true, false]);

test('throws when the booking already has a paid online transaction', function () {
    $bookingRepository = FakeBookingRepository::empty();
    $booking = makePaidOnlineBooking();
    $bookingId = $bookingRepository->save($booking);
    $booking = $booking->withId($bookingId);

    $paid = Transaction::forPaymentService(
        bookingId: $bookingId,
        amount: Price::from(5000, Currency::fromCode('EUR')),
        externalId: 'tr_paid_existing',
        checkoutUrl: Uri::parse('https://checkout.example.test/paid'),
        gateway: 'mollie',
        gatewayUrl: Uri::parse('https://gateway.example.test/pay/tr_paid_existing'),
        expiresAt: new DateTimeImmutable('2026-03-21 12:00:00'),
    )->complete()->withCreatedAt(new DateTimeImmutable('2026-03-18 11:00:00'));

    $transactionRepository = FakeTransactionRepository::withTransactions($paid);
    $gateway = new FakePaymentGateway(
        id: 'mollie',
        verifyPaymentUsing: static fn(Transaction $transaction): Transaction => $transaction,
    );

    $useCase = new ResolveBookingPaymentLink(
        bookingRepository: $bookingRepository,
        transactionRepository: $transactionRepository,
        gatewayRepository: FakeGatewayRepository::withGateways([$gateway]),
        clock: makeResolvePaymentLinkClock(),
    );

    expect(fn() => $useCase->execute($booking->reference->toString()))
        ->toThrow(DomainException::class, 'Booking has already been paid.');
});

test('sends a payment-link email for a pending online booking', function () {
    $bookingRepository = FakeBookingRepository::empty();
    $booking = makePaidOnlineBooking();
    $bookingId = $bookingRepository->save($booking);
    $booking = $booking->withId($bookingId);

    $transaction = Transaction::forPaymentService(
        bookingId: $bookingId,
        amount: Price::from(5000, Currency::fromCode('EUR')),
        externalId: 'tr_payment_link_email',
        checkoutUrl: Uri::parse('https://checkout.example.test/pay'),
        gateway: 'mollie',
        gatewayUrl: Uri::parse('https://gateway.example.test/pay/tr_payment_link_email'),
        expiresAt: new DateTimeImmutable('2026-03-20 12:00:00'),
    );
    $transactionRepository = FakeTransactionRepository::withTransactions($transaction);
    $gateway = new FakePaymentGateway(
        id: 'mollie',
        verifyPaymentUsing: static fn(Transaction $candidate): Transaction => $candidate,
    );
    $resolvePaymentLink = new ResolveBookingPaymentLink(
        bookingRepository: $bookingRepository,
        transactionRepository: $transactionRepository,
        gatewayRepository: FakeGatewayRepository::withGateways([$gateway]),
        clock: makeResolvePaymentLinkClock(),
    );
    $emailTrigger = new FakeBookingEmailTrigger();
    $useCase = new SendBookingPaymentLink(
        bookingRepository: $bookingRepository,
        resolveBookingPaymentLink: $resolvePaymentLink,
        bookingEmailTrigger: $emailTrigger,
    );

    $response = $useCase->execute($booking->reference->toString());

    expect($response->transaction->externalId)->toBe('tr_payment_link_email')
        ->and($emailTrigger->lastCall()['trigger'] ?? null)->toBe(EmailTrigger::BOOKING_PAYMENT_LINK)
        ->and($emailTrigger->lastCall()['bookingId'] ?? null)->toBe($bookingId);
});

test('renews a lapsed reservation only when its places are available', function (bool $hasCapacity, BookingStatus $status) {
    $event = \Tests\Support\FakeEventFactory::create(2, [
        \Contexis\Events\Event\Infrastructure\EventMeta::BOOKING_CAPACITY => 2,
    ]);
    $ticket = $event->tickets->first();
    $attendees = AttendeeCollection::from(
        new \Contexis\Events\Booking\Domain\Attendee($ticket->id, $ticket->price, null),
        new \Contexis\Events\Booking\Domain\Attendee($ticket->id, $ticket->price, null),
    );
    $booking = makePaidOnlineBooking($attendees)
        ->withBookingStatus($status)
        ->withPaymentReservation(new DateTimeImmutable('2026-03-16 11:30:00'));
    $bookings = FakeBookingRepository::empty();
    $bookingId = $bookings->save($booking);
    if (!$hasCapacity) {
        $other = makePaidOnlineBooking(AttendeeCollection::from(
            new \Contexis\Events\Booking\Domain\Attendee($ticket->id, $ticket->price, null),
        ), 'BOOK-3002')->withBookingStatus(BookingStatus::APPROVED);
        $bookings->save($other);
    }
    $previous = Transaction::forPaymentService(
        $bookingId,
        $booking->priceSummary->finalPrice,
        'tr_previous',
        Uri::parse('https://checkout.example.test/previous'),
        'mollie',
        Uri::parse('https://gateway.example.test/pay/tr_previous'),
    );
    $transactions = FakeTransactionRepository::withTransactions($previous);
    $gateway = Mockery::mock(
        \Contexis\Events\Payment\Domain\PaymentGateway::class,
        \Contexis\Events\Payment\Domain\ReservesBookingCapacity::class,
    );
    $gateway->allows('getId')->andReturn('mollie');
    $gateway->expects('verifyPayment')->with($previous)->andReturn($previous->expire());
    $checkout = Transaction::forPaymentService(
        $bookingId,
        $booking->priceSummary->finalPrice,
        'tr_renewed',
        Uri::parse('https://checkout.example.test/renewed'),
        'mollie',
        Uri::parse('https://gateway.example.test/pay/tr_renewed'),
    );
    if ($hasCapacity) {
        $gateway->expects('reservationMinutes')->andReturn(30);
        $gateway->expects('initiateReservedPayment')
            ->withArgs(fn (Booking $pending, Price $price, int $attempt): bool =>
                $bookings->find($bookingId)->status === BookingStatus::PENDING
                && $pending->reference === $booking->reference && $attempt === 1)
            ->andReturn($checkout);
    } else {
        $gateway->shouldNotReceive('initiateReservedPayment');
    }
    $resolve = new ResolveBookingPaymentLink(
        $bookings,
        $transactions,
        FakeGatewayRepository::withGateways([$gateway]),
        makeResolvePaymentLinkClock('2026-03-16 12:00:00'),
        eventRepository: \Tests\Support\FakeEventRepository::one($event),
    );

    if (!$hasCapacity) {
        expect(fn () => $resolve->execute($booking->reference->toString(), allowRenewal: true))
            ->toThrow(DomainException::class, 'The booked places are no longer available.');
        expect($bookings->find($bookingId)->status)->toBe($status);
        return;
    }

    expect($resolve->execute($booking->reference->toString(), allowRenewal: true)->externalId)->toBe('tr_renewed');
    expect($bookings->find($bookingId)->paymentReservationEndsAt?->format('H:i'))->toBe('12:30');
})->with([true, false])->with([BookingStatus::EXPIRED, BookingStatus::PENDING]);

test('renewal requires a signed request and no unresolved checkout attempt', function (bool $signed, ?int $attempt, string $message) {
    $bookings = FakeBookingRepository::empty();
    $booking = makePaidOnlineBooking()->withPaymentReservation(new DateTimeImmutable('2026-03-18 12:00:00'));
    $id = $bookings->save($booking->withPaymentAttemptInProgress($attempt));
    $gateway = Mockery::mock(
        \Contexis\Events\Payment\Domain\PaymentGateway::class,
        \Contexis\Events\Payment\Domain\ReservesBookingCapacity::class,
    );
    $gateway->allows('getId')->andReturn('mollie');
    $gateway->shouldNotReceive('initiateReservedPayment');
    $resolve = new ResolveBookingPaymentLink(
        $bookings,
        FakeTransactionRepository::empty(),
        FakeGatewayRepository::withGateways([$gateway]),
        makeResolvePaymentLinkClock(),
    );

    expect(fn () => $resolve->execute($booking->reference->toString(), allowRenewal: $signed))
        ->toThrow(DomainException::class, $message);
    expect($bookings->find($id)->paymentReservationEndsAt)->toEqual($booking->paymentReservationEndsAt);
})->with([
    'unsigned' => [false, null, 'The payment reservation has ended.'],
    'unresolved attempt' => [true, 0, 'The previous payment is still being processed.'],
]);

test('replays the recorded Mollie attempt after a checkout creation timeout', function () {
    $bookings = FakeBookingRepository::empty();
    $booking = makePaidOnlineBooking()->withPaymentReservation(new DateTimeImmutable('2026-03-18 12:30:00'));
    $id = $bookings->save($booking);
    $transactions = FakeTransactionRepository::empty();
    $gateway = Mockery::mock(
        \Contexis\Events\Payment\Domain\PaymentGateway::class,
        \Contexis\Events\Payment\Domain\ReservesBookingCapacity::class,
    );
    $gateway->allows('getId')->andReturn('mollie');
    $checkout = Transaction::forPaymentService(
        $id,
        $booking->priceSummary->finalPrice,
        'tr_recovered',
        Uri::parse('https://checkout.example.test/recovered'),
        'mollie',
        Uri::parse('https://gateway.example.test/pay/tr_recovered'),
    );
    $attempt = fn ($pending, $amount, $attempt) => $attempt === 0 && $bookings->find($id)?->paymentAttemptInProgress === 0;
    $gateway->expects('initiateReservedPayment')->withArgs($attempt)->ordered()->andThrow(new RuntimeException('Timeout'));
    $gateway->expects('initiateReservedPayment')->withArgs($attempt)->ordered()->andReturn($checkout);

    $resolve = new ResolveBookingPaymentLink(
        $bookings,
        $transactions,
        FakeGatewayRepository::withGateways([$gateway]),
        makeResolvePaymentLinkClock(),
    );

    expect(fn () => $resolve->execute($booking->reference->toString()))->toThrow(RuntimeException::class, 'Timeout');
    expect($bookings->find($id)?->paymentAttemptInProgress)->toBe(0);
    expect($resolve->execute($booking->reference->toString())->externalId)->toBe('tr_recovered');
    expect($bookings->find($id)?->paymentAttemptInProgress)->toBeNull();
    expect($transactions->findByBookingId($id))->toHaveCount(1);
});
