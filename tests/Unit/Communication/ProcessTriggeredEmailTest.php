<?php

declare(strict_types=1);

use Contexis\Events\Communication\Application\BookingEmailWarnings;
use Contexis\Events\Communication\Application\ResolveEmailRecipient;
use Contexis\Events\Communication\Application\Services\LoadBookingEmailContext;
use Contexis\Events\Communication\Application\Services\SendBookingEmails;
use Contexis\Events\Communication\Infrastructure\EmailTemplateTokenReplacer;
use Contexis\Events\Event\Application\Service\IcalEventCalendarExporter;
use Contexis\Events\Event\Infrastructure\EventMeta;
use Contexis\Events\Communication\Infrastructure\TiptapDocumentRenderer;
use Contexis\Events\Communication\Infrastructure\TiptapEmailBodyRenderer;
use Contexis\Events\Communication\Application\DTOs\BookingEmailDeliveryResult;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;
use Contexis\Events\Communication\Domain\Enums\EmailTemplateKey;
use Contexis\Events\Communication\Infrastructure\DefaultEmailTemplatePresetProvider;
use Contexis\Events\Person\Domain\Person;
use Contexis\Events\Person\Domain\PersonId;
use Contexis\Events\Communication\Domain\ValueObjects\EventMailSettings;
use Contexis\Events\Shared\Domain\ValueObjects\Email;
use Tests\Support\FakeAttendeeRepository;
use Tests\Support\FakeBookingRepository;
use Tests\Support\FakeBookingOptions;
use Tests\Support\FakeEmailSender;
use Tests\Support\FakeEventMailTemplateOverrideStore;
use Tests\Support\FakeEventMailSettingsProvider;
use Tests\Support\FakeEmailTemplateOverrideStore;
use Tests\Support\FakeEventFactory;
use Tests\Support\FakeEventRepository;
use Tests\Support\FakeLocationRepository;
use Tests\Support\FakeMailBookingFactory;
use Tests\Support\FakePersonRepository;
use Tests\Support\FakeTransactionRepository;

function makeTriggeredEmailProcessor(
    FakeBookingRepository $bookingRepository,
    FakeEventRepository $eventRepository,
    FakeAttendeeRepository $attendeeRepository,
    FakeTransactionRepository $transactionRepository,
    FakeEmailSender $emailSender,
    ?FakeEmailTemplateOverrideStore $overrideStore = null,
    ?FakeBookingOptions $bookingOptions = null,
    ?FakeEventMailTemplateOverrideStore $eventOverrideStore = null,
    ?FakePersonRepository $personRepository = null,
    ?FakeEventMailSettingsProvider $eventMailSettingsProvider = null,
    ?\Contexis\Events\Communication\Application\Contracts\EmailBodyRenderer $bodyRenderer = null,
    ?\Contexis\Events\Communication\Application\Contracts\EmailOptions $emailOptions = null,
): SendBookingEmails {
    $personRepository ??= new FakePersonRepository();

    return new SendBookingEmails(
        new LoadBookingEmailContext(
            bookingRepository: $bookingRepository,
            eventRepository: $eventRepository,
            attendeeRepository: $attendeeRepository,
            transactionRepository: $transactionRepository,
            locationRepository: new FakeLocationRepository(),
            personRepository: $personRepository,
        ),
        new DefaultEmailTemplatePresetProvider(),
        $overrideStore ?? new FakeEmailTemplateOverrideStore(),
        $eventOverrideStore ?? new FakeEventMailTemplateOverrideStore(),
        $eventMailSettingsProvider ?? new FakeEventMailSettingsProvider(),
        new \Contexis\Events\Communication\Application\Services\EventCalendarAttachment(new IcalEventCalendarExporter()),
        $bodyRenderer ?? new TiptapEmailBodyRenderer(
            new TiptapDocumentRenderer(),
            new EmailTemplateTokenReplacer(),
        ),
        new EmailTemplateTokenReplacer(),
        new ResolveEmailRecipient(
            $eventRepository,
            $personRepository,
            $bookingOptions ?? new FakeBookingOptions(),
        ),
        $emailSender,
        $emailOptions ?? new \Tests\Support\FakeEmailOptions(),
    );
}

test('passes each template target to the email body renderer', function (): void {
    $event = FakeEventFactory::create(209);
    $bookings = FakeBookingRepository::empty();
    $bookingId = $bookings->save(FakeMailBookingFactory::create($event->id));
    $renderer = Mockery::mock(\Contexis\Events\Communication\Application\Contracts\EmailBodyRenderer::class);
    $rendered = new \Contexis\Events\Communication\Application\DTOs\RenderedEmailBody(content: 'Message', isHtml: false);
    $renderer->shouldReceive('render')->once()->withArgs(static fn ($body, $context, $target): bool => $target === \Contexis\Events\Communication\Domain\Enums\EmailTarget::CUSTOMER)->andReturn($rendered);
    $renderer->shouldReceive('render')->once()->withArgs(static fn ($body, $context, $target): bool => $target === \Contexis\Events\Communication\Domain\Enums\EmailTarget::ADMIN)->andReturn($rendered);
    $processor = makeTriggeredEmailProcessor(
        $bookings, FakeEventRepository::one($event), FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(), new FakeEmailSender(),
        overrideStore: new FakeEmailTemplateOverrideStore([
            EmailTemplateKey::ADMIN_BOOKING_CONFIRMED_MANUAL->value => [
                'recipientConfig' => ['sendToBookingAdmin' => true, 'sendToWpAdmin' => false],
            ],
        ]),
        bookingOptions: new FakeBookingOptions(adminNotificationEmail: Email::tryFrom('admin@example.com')),
        bodyRenderer: $renderer,
    );

    $processor->trigger(EmailTrigger::BOOKING_CONFIRMED_MANUAL, $bookingId);
});

test('sends separate customer and admin emails for booking outcomes', function (EmailTrigger $trigger, EmailTemplateKey $adminKey) {
    $event = FakeEventFactory::create(209);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $emailSender = new FakeEmailSender();
    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(),
        $emailSender,
        new FakeEmailTemplateOverrideStore([
            $adminKey->value => [
                'recipientConfig' => ['sendToBookingAdmin' => true, 'sendToWpAdmin' => false],
            ],
        ]),
        bookingOptions: new FakeBookingOptions(adminNotificationEmail: Email::tryFrom('admin@example.com')),
    );

    $result = $processor->trigger($trigger, $bookingId);

    expect($result->deliveries)->toHaveCount(2)
        ->and(array_map(static fn ($email) => $email->to->toString(), $emailSender->sentEmails))
        ->toBe(['booking@example.test', 'admin@example.com'])
        ->and($result->deliveries[1]->key)->toBe($adminKey)
        ->and($result->deliveries[1]->status)->toBe(BookingEmailDeliveryResult::STATUS_SENT);

    $adminMail = $emailSender->sentEmails[1];
    expect($adminMail->body)->toContain('BOOK-MAIL-1001', $event->name)
        ->not->toContain('{{', 'ctx_events_booking_payment');

    if ($trigger !== EmailTrigger::BOOKING_CONFIRMED_MANUAL) {
        expect($adminMail->subject)->toContain('BOOK-MAIL-1001')
            ->and($adminMail->body)->toContain('Max Mustermann', '50');
    }
})->with([
    [EmailTrigger::BOOKING_CONFIRMED_MANUAL, EmailTemplateKey::ADMIN_BOOKING_CONFIRMED_MANUAL],
    [EmailTrigger::BOOKING_CONFIRMED_ONLINE, EmailTemplateKey::ADMIN_BOOKING_CONFIRMED_ONLINE],
    [EmailTrigger::BOOKING_PAYMENT_FAILED, EmailTemplateKey::ADMIN_BOOKING_PAYMENT_FAILED],
]);

test('only sends admin mail to the responsible person when the event requires it', function () {
    $event = FakeEventFactory::create(208);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $person = new Person(
        id: $event->personId ?? PersonId::from(1),
        status: \Contexis\Events\Shared\Domain\ValueObjects\Status::Published,
        givenName: 'Alex', familyName: 'Example',
        email: Email::tryFrom('responsible@example.com'),
    );
    $emailSender = new FakeEmailSender();
    $processor = makeTriggeredEmailProcessor(
        $bookingRepository, FakeEventRepository::one($event), FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(), $emailSender,
        new FakeEmailTemplateOverrideStore([
            EmailTemplateKey::ADMIN_BOOKING_CONFIRMED_MANUAL->value => [
                'recipientConfig' => ['customRecipients' => ['other@example.com']],
            ],
        ]),
        personRepository: new FakePersonRepository($person),
        eventMailSettingsProvider: new FakeEventMailSettingsProvider([
            $event->id->toInt() => new EventMailSettings(adminMailsOnlyToResponsible: true),
        ]),
    );

    $processor->trigger(EmailTrigger::BOOKING_CONFIRMED_MANUAL, $bookingId);
    expect(array_map(static fn ($email) => $email->to->toString(), $emailSender->sentEmails))
        ->toBe(['booking@example.test', 'responsible@example.com']);
});

test('sends the customer mail and skips unresolved admin mail for pending manual bookings', function () {
    $event = FakeEventFactory::create(210);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $attendeeRepository = FakeAttendeeRepository::empty();
    $transactionRepository = FakeTransactionRepository::empty();
    $emailSender = new FakeEmailSender();
    $overrideStore = new FakeEmailTemplateOverrideStore([
        EmailTemplateKey::ADMIN_BOOKING_PENDING_MANUAL->value => [
            'recipientConfig' => [
                'sendToEventContact' => false,
                'sendToEventPerson' => false,
                'sendToBookingAdmin' => false,
                'sendToWpAdmin' => false,
                'customRecipients' => [],
            ],
        ],
    ]);

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        $attendeeRepository,
        $transactionRepository,
        $emailSender,
        $overrideStore,
    );

    $result = $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, $bookingId);

    expect($bookingRepository->lastFindArg)->toEqual($bookingId);
    expect($attendeeRepository->lastFindArg)->toEqual($bookingId);
    expect($transactionRepository->lastFindArg)->toEqual($bookingId);
    expect($emailSender->lastEmail?->to->toString())->toBe('booking@example.test');
    expect($emailSender->lastEmail?->subject)->toBe('We received your booking');
    expect($result->deliveries)->toHaveCount(2);
    expect(array_map(
        static fn ($delivery): string => $delivery->status,
        $result->deliveries,
    ))->toContain('sent', 'skipped');
});

test('records skipped admin delivery when no admin recipient can be resolved', function () {
    $event = FakeEventFactory::create(211);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $attendeeRepository = FakeAttendeeRepository::empty();
    $transactionRepository = FakeTransactionRepository::empty();
    $emailSender = new FakeEmailSender();

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        $attendeeRepository,
        $transactionRepository,
        $emailSender,
    );

    $result = $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, $bookingId);

    expect($emailSender->lastEmail?->to->toString())->toBe('booking@example.test');
    expect($result->deliveries)->toHaveCount(2);
    expect(array_values(array_filter(
        $result->deliveries,
        static fn (BookingEmailDeliveryResult $delivery): bool =>
            $delivery->status === BookingEmailDeliveryResult::STATUS_SKIPPED
            && $delivery->reason === 'recipient_not_resolved',
    )))->toHaveCount(1);
});

test('sends admin emails to configured recipients', function () {
    $event = FakeEventFactory::create(213);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $attendeeRepository = FakeAttendeeRepository::empty();
    $transactionRepository = FakeTransactionRepository::empty();
    $emailSender = new FakeEmailSender();
    $overrideStore = new FakeEmailTemplateOverrideStore([
        EmailTemplateKey::ADMIN_BOOKING_PENDING_MANUAL->value => [
            'recipientConfig' => [
                'sendToBookingAdmin' => true,
                'sendToWpAdmin' => false,
                'customRecipients' => ['ops@example.com'],
            ],
        ],
    ]);
    $bookingOptions = new FakeBookingOptions(adminNotificationEmail: Email::tryFrom('booking-admin@example.com'));

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        $attendeeRepository,
        $transactionRepository,
        $emailSender,
        $overrideStore,
        $bookingOptions,
    );

    $result = $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, $bookingId);

    expect($result->deliveries)->toHaveCount(3);
    expect(array_map(
        static fn (BookingEmailDeliveryResult $delivery): string => $delivery->recipient->toString(),
        $result->deliveries	
    ))->toEqualCanonicalizing([
        'booking@example.test',
        'booking-admin@example.com',
        'ops@example.com',
    ]);
});

test('sends admin mails to the responsible person when enabled for the event', function () {
    $event = FakeEventFactory::create(219);
    $personId = $event->personId ?? PersonId::from(1);
    $person = new Person(
        id: $personId,
        status: \Contexis\Events\Shared\Domain\ValueObjects\Status::Published,
        givenName: 'Ada',
        familyName: 'Lovelace',
        email: Email::tryFrom('responsible@example.com'),
    );
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $emailSender = new FakeEmailSender();
    $overrideStore = new FakeEmailTemplateOverrideStore([
        EmailTemplateKey::ADMIN_BOOKING_PENDING_MANUAL->value => [
            'recipientConfig' => [
                'sendToEventContact' => false,
                'sendToEventPerson' => false,
                'sendToBookingAdmin' => false,
                'sendToWpAdmin' => false,
                'customRecipients' => [],
            ],
        ],
    ]);

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(),
        $emailSender,
        overrideStore: $overrideStore,
        personRepository: new FakePersonRepository($person),
        eventMailSettingsProvider: new FakeEventMailSettingsProvider([
            $event->id->toInt() => new EventMailSettings(sendAdminMailsToResponsible: true),
        ]),
    );

    $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, $bookingId);

    expect(array_map(
        static fn ($email): string => $email->to->toString(),
        $emailSender->sentEmails,
    ))->toEqualCanonicalizing(['booking@example.test', 'responsible@example.com']);
});

test('sends the responsible booking template only to the event responsible person', function () {
    $event = FakeEventFactory::create(221);
    $personId = $event->personId ?? PersonId::from(1);
    $person = new Person(
        id: $personId,
        status: \Contexis\Events\Shared\Domain\ValueObjects\Status::Published,
        givenName: 'Ada',
        familyName: 'Lovelace',
        email: Email::tryFrom('responsible@example.com'),
    );
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $emailSender = new FakeEmailSender();

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(),
        $emailSender,
        personRepository: new FakePersonRepository($person),
    );

    $result = $processor->trigger(EmailTrigger::RESPONSIBLE_BOOKING_CREATED, $bookingId);

    expect($result->deliveries)->toHaveCount(1)
        ->and($result->deliveries[0]->key)->toBe(EmailTemplateKey::RESPONSIBLE_BOOKING_CREATED)
        ->and($emailSender->lastEmail?->to->toString())->toBe('responsible@example.com')
        ->and($emailSender->lastEmail?->subject)->toBe('A new booking was received')
        ->and($emailSender->lastEmail?->body)->toContain($event->name);
});

test('only warns about an unresolved event contact when a responsible person is assigned', function (bool $assigned) {
    $event = FakeEventFactory::create(221, [EventMeta::PERSON_ID => $assigned ? 1 : 0]);

    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $emailSender = new FakeEmailSender();
    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(),
        $emailSender,
    );

    $result = $processor->trigger(EmailTrigger::RESPONSIBLE_BOOKING_CREATED, $bookingId);

    expect($emailSender->lastEmail)->toBeNull()
        ->and($result->deliveries)->toHaveCount(1)
        ->and($result->deliveries[0]->status)->toBe(BookingEmailDeliveryResult::STATUS_SKIPPED)
        ->and(BookingEmailWarnings::messages($result))->toBe(
            $assigned ? ['Email warning for event contact: recipient could not be resolved.'] : [],
        );
})->with([true, false]);

test('uses the responsible person as Reply-To when enabled for the event', function () {
    $event = FakeEventFactory::create(220);
    $personId = $event->personId ?? PersonId::from(1);
    $person = new Person(
        id: $personId,
        status: \Contexis\Events\Shared\Domain\ValueObjects\Status::Published,
        givenName: 'Ada',
        familyName: 'Lovelace',
        email: Email::tryFrom('responsible@example.com'),
    );
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $emailSender = new FakeEmailSender();
    $overrideStore = new FakeEmailTemplateOverrideStore([
        EmailTemplateKey::BOOKING_PENDING_MANUAL->value => [
            'replyTo' => 'template@example.com',
        ],
    ]);

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(),
        $emailSender,
        overrideStore: $overrideStore,
        personRepository: new FakePersonRepository($person),
        eventMailSettingsProvider: new FakeEventMailSettingsProvider([
            $event->id->toInt() => new EventMailSettings(responsibleAsReplyTo: true),
        ]),
        emailOptions: new \Tests\Support\FakeEmailOptions(new Email('general@example.test')),
    );

    $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, $bookingId);

    expect($emailSender->lastEmail?->replyTo?->toString())->toBe('responsible@example.com');
});

test('logs failed sends', function () {
    $event = FakeEventFactory::create(212);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $attendeeRepository = FakeAttendeeRepository::empty();
    $transactionRepository = FakeTransactionRepository::empty();
    $emailSender = new FakeEmailSender();
    $emailSender->shouldSucceed = false;

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        $attendeeRepository,
        $transactionRepository,
        $emailSender
    );

    $result = $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, $bookingId);

    expect($result->hasFailures())->toBeTrue();
		
});

test('event mail overrides take precedence over global template overrides during sending', function () {
    $event = FakeEventFactory::create(214);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $attendeeRepository = FakeAttendeeRepository::empty();
    $transactionRepository = FakeTransactionRepository::empty();
    $emailSender = new FakeEmailSender();
    $overrideStore = new FakeEmailTemplateOverrideStore([
        EmailTemplateKey::BOOKING_PENDING_MANUAL->value => [
            'subject' => 'Global override subject',
            'body' => 'Global override body',
            'replyTo' => 'global@example.test',
        ],
    ]);
    $eventOverrideStore = new FakeEventMailTemplateOverrideStore([
        $event->id->toInt() => [
            EmailTemplateKey::BOOKING_PENDING_MANUAL->value => [
                'key' => EmailTemplateKey::BOOKING_PENDING_MANUAL->value,
                'enabled' => true,
                'subject' => 'Event-specific subject',
                'body' => 'Event-specific body',
                'replyTo' => 'event@example.test',
            ],
        ],
    ]);

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        $attendeeRepository,
        $transactionRepository,
        $emailSender,
        overrideStore: $overrideStore,
        eventOverrideStore: $eventOverrideStore,
        emailOptions: new \Tests\Support\FakeEmailOptions(new Email('general@example.test')),
    );

    $result = $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, $bookingId);

    expect($result->deliveries)->toHaveCount(2);
    expect($emailSender->lastEmail?->subject)->toBe('Event-specific subject');
    expect($emailSender->lastEmail?->body)->toBe('Event-specific body');
    expect($emailSender->lastEmail?->replyTo?->toString())->toBe('general@example.test');
});

test('replaces template tokens in the subject during sending', function () {
    $event = FakeEventFactory::create(217);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $attendeeRepository = FakeAttendeeRepository::empty();
    $transactionRepository = FakeTransactionRepository::empty();
    $emailSender = new FakeEmailSender();
    $overrideStore = new FakeEmailTemplateOverrideStore([
        EmailTemplateKey::BOOKING_PENDING_MANUAL->value => [
            'subject' => 'Booking {{booking.reference}} for {{event.name}}',
        ],
    ]);

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        $attendeeRepository,
        $transactionRepository,
        $emailSender,
        overrideStore: $overrideStore,
    );

    $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, $bookingId);

    expect($emailSender->lastEmail?->subject)->toBe(
        'Booking BOOK-MAIL-1001 for ' . $event->name,
    );
});

test('passes cancellation reason into cancelled booking emails', function () {
    $event = FakeEventFactory::create(218);
    $bookingRepository = FakeBookingRepository::empty();
    $bookingId = $bookingRepository->save(FakeMailBookingFactory::create($event->id));
    $attendeeRepository = FakeAttendeeRepository::empty();
    $transactionRepository = FakeTransactionRepository::empty();
    $emailSender = new FakeEmailSender();
    $overrideStore = new FakeEmailTemplateOverrideStore([
        EmailTemplateKey::BOOKING_CANCELLED->value => [
            'subject' => 'Cancelled',
            'body' => 'Reason: {{booking.cancellation_reason}}',
        ],
    ]);

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::one($event),
        $attendeeRepository,
        $transactionRepository,
        $emailSender,
        overrideStore: $overrideStore,
    );

    $result = $processor->trigger(
        EmailTrigger::BOOKING_CANCELLED,
        $bookingId,
        'Speaker is ill',
    );

    expect($result->deliveries)->toHaveCount(2);
    expect($emailSender->lastEmail?->body)->toContain('Reason: Speaker is ill');
});

test('notifies the configured admin and customer when a booking is denied or cancelled', function (EmailTrigger $trigger, EmailTemplateKey $key, string $action): void {
    $event = FakeEventFactory::create(219);
    $bookings = FakeBookingRepository::empty();
    $bookingId = $bookings->save(FakeMailBookingFactory::create($event->id));
    $sender = new FakeEmailSender();
    $processor = makeTriggeredEmailProcessor(
        $bookings,
        FakeEventRepository::one($event),
        FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(),
        $sender,
        overrideStore: new FakeEmailTemplateOverrideStore([
            $key->value => ['recipientConfig' => ['sendToBookingAdmin' => true, 'sendToWpAdmin' => false]],
        ]),
        bookingOptions: new FakeBookingOptions(adminNotificationEmail: Email::tryFrom('admin@example.com')),
    );

    $result = $processor->trigger($trigger, $bookingId);

    expect($result->deliveries)->toHaveCount(2)
        ->and(array_map(static fn ($mail): string => $mail->to->toString(), $sender->sentEmails))
        ->toBe(['booking@example.test', 'admin@example.com'])
        ->and($result->deliveries[1]->key)->toBe($key)
        ->and($sender->sentEmails[1]->body)->toContain('BOOK-MAIL-1001', $event->name, $action);
})->with([
    [EmailTrigger::BOOKING_DENIED, EmailTemplateKey::ADMIN_BOOKING_DENIED, 'denied'],
    [EmailTrigger::BOOKING_CANCELLED, EmailTemplateKey::ADMIN_BOOKING_CANCELLED, 'cancelled'],
]);

test('calendar attachment follows confirmation, customer target and actual booking status despite legacy settings', function (EmailTrigger $trigger, \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus $status, bool $expected): void {
    $event = FakeEventFactory::create(215);
    $bookings = FakeBookingRepository::empty();
    $bookingId = $bookings->save(FakeMailBookingFactory::create($event->id)->withBookingStatus($status));
    $sender = new FakeEmailSender();
    $overrides = [];
    foreach ((new DefaultEmailTemplatePresetProvider())->all()->findByTrigger($trigger) as $preset) {
        $overrides[$preset->key->value] = [
            'attachIcal' => !$expected,
            'recipientConfig' => ['sendToBookingAdmin' => true, 'sendToWpAdmin' => false],
        ];
    }
    $processor = makeTriggeredEmailProcessor(
        $bookings, FakeEventRepository::one($event), FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(), $sender,
        overrideStore: new FakeEmailTemplateOverrideStore($overrides),
        bookingOptions: new FakeBookingOptions(adminNotificationEmail: new Email('admin@example.test')),
        eventOverrideStore: new FakeEventMailTemplateOverrideStore([$event->id->toInt() => $overrides]),
    );
    $processor->trigger($trigger, $bookingId);
    $customer = array_values(array_filter($sender->sentEmails, static fn ($mail): bool => $mail->to->toString() === 'booking@example.test'));
    expect($customer)->toHaveCount(1)->and($customer[0]->attachments)->toHaveCount($expected ? 1 : 0);
    foreach ($sender->sentEmails as $mail) {
        if ($mail->to->toString() !== 'booking@example.test') {
            expect($mail->attachments)->toBeEmpty();
        }
    }
    if ($expected) {
        expect($customer[0]->attachments[0]->filename)->toEndWith('.ics')
            ->and($customer[0]->attachments[0]->content)->toContain('BEGIN:VCALENDAR', 'BEGIN:VEVENT', 'SUMMARY:');
    }
})->with([
    [EmailTrigger::BOOKING_CONFIRMED_MANUAL, \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus::APPROVED, true],
    [EmailTrigger::BOOKING_CONFIRMED_ONLINE, \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus::APPROVED, true],
    [EmailTrigger::BOOKING_CONFIRMED_MANUAL, \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus::PENDING, false],
    [EmailTrigger::BOOKING_CONFIRMED_ONLINE, \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus::CANCELED, false],
    [EmailTrigger::BOOKING_PENDING_MANUAL, \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus::APPROVED, false],
    [EmailTrigger::BOOKING_PAYMENT_LINK, \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus::APPROVED, false],
    [EmailTrigger::BOOKING_CANCELLED, \Contexis\Events\Booking\Domain\ValueObjects\BookingStatus::APPROVED, false],
]);

test('skips matching templates when booking context cannot be loaded', function () {
    $bookingRepository = FakeBookingRepository::empty();
    $attendeeRepository = FakeAttendeeRepository::empty();
    $transactionRepository = FakeTransactionRepository::empty();
    $emailSender = new FakeEmailSender();

    $processor = makeTriggeredEmailProcessor(
        $bookingRepository,
        FakeEventRepository::empty(),
        $attendeeRepository,
        $transactionRepository,
        $emailSender,
    );

    $result = $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, \Contexis\Events\Booking\Domain\ValueObjects\BookingId::from(999));

    expect($bookingRepository->lastFindArg?->toInt())->toBe(999);
    expect($attendeeRepository->lastFindArg)->toBeNull();
    expect($transactionRepository->lastFindArg)->toBeNull();
    expect($result->deliveries)->toHaveCount(2);
});

test('falls back to the shared reply address when the responsible person has no address', function (): void {
    $event = FakeEventFactory::create(1220);
    $bookings = FakeBookingRepository::empty();
    $bookingId = $bookings->save(FakeMailBookingFactory::create($event->id));
    $sender = new FakeEmailSender();
    $processor = makeTriggeredEmailProcessor(
        $bookings, FakeEventRepository::one($event), FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(), $sender,
        eventMailSettingsProvider: new FakeEventMailSettingsProvider([
            $event->id->toInt() => new EventMailSettings(responsibleAsReplyTo: true),
        ]),
        emailOptions: new \Tests\Support\FakeEmailOptions(new Email('general@example.test')),
    );
    $processor->trigger(EmailTrigger::BOOKING_PENDING_MANUAL, $bookingId);
    expect($sender->lastEmail?->replyTo?->toString())->toBe('general@example.test');
});

test('a customer reminder does not repeat the admin confirmation', function (): void {
    $event = FakeEventFactory::create(212);
    $bookings = FakeBookingRepository::empty();
    $id = $bookings->save(FakeMailBookingFactory::create($event->id));
    $sender = new FakeEmailSender();
    $processor = makeTriggeredEmailProcessor(
        $bookings, FakeEventRepository::one($event), FakeAttendeeRepository::empty(),
        FakeTransactionRepository::empty(), $sender,
        overrideStore: new FakeEmailTemplateOverrideStore([
            EmailTemplateKey::ADMIN_BOOKING_CONFIRMED_ONLINE->value => [
                'recipientConfig' => ['customRecipients' => ['admin@example.test']],
            ],
        ]),
    );
    $processor->trigger(EmailTrigger::BOOKING_CONFIRMED_ONLINE, $id, onlyTarget: \Contexis\Events\Communication\Domain\Enums\EmailTarget::CUSTOMER);

    expect($sender->sentEmails)->toHaveCount(1)
        ->and($sender->sentEmails[0]->to->toString())->toBe('booking@example.test');
});
