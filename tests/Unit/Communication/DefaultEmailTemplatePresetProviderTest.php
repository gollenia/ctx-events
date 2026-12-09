<?php

declare(strict_types=1);

use Contexis\Events\Communication\Domain\Enums\EmailTarget;
use Contexis\Events\Communication\Domain\Enums\EmailTemplateKey;
use Contexis\Events\Communication\Infrastructure\DefaultEmailTemplatePresetProvider;

test('provides all v1 communication presets', function () {
    $provider = new DefaultEmailTemplatePresetProvider();
    $presets = $provider->all();

    expect($presets->count())->toBe(count(EmailTemplateKey::cases()));
    expect($provider->find(EmailTemplateKey::BOOKING_PENDING_MANUAL))->not->toBeNull();
    expect($provider->find(EmailTemplateKey::BOOKING_PAYMENT_LINK))->not->toBeNull();
    expect($provider->find(EmailTemplateKey::ADMIN_BOOKING_CREATED_ONLINE))->not->toBeNull();
    expect($provider->find(EmailTemplateKey::RESPONSIBLE_BOOKING_CREATED))->not->toBeNull();
});

test('provides admin templates for denied and cancelled bookings', function (EmailTemplateKey $key, \Contexis\Events\Communication\Domain\Enums\EmailTrigger $trigger): void {
    $preset = (new DefaultEmailTemplatePresetProvider())->find($key);

    expect($preset)->not->toBeNull()
        ->and($preset?->definition->target)->toBe(EmailTarget::ADMIN)
        ->and($preset?->definition->trigger)->toBe($trigger)
        ->and($preset?->definition->enabled)->toBeTrue();
})->with([
    [EmailTemplateKey::ADMIN_BOOKING_DENIED, \Contexis\Events\Communication\Domain\Enums\EmailTrigger::BOOKING_DENIED],
    [EmailTemplateKey::ADMIN_BOOKING_CANCELLED, \Contexis\Events\Communication\Domain\Enums\EmailTrigger::BOOKING_CANCELLED],
]);

test('marks admin presets with admin target', function () {
    $provider = new DefaultEmailTemplatePresetProvider();
    $preset = $provider->find(EmailTemplateKey::ADMIN_BOOKING_PENDING_MANUAL);

    expect($preset)->not->toBeNull();
    expect($preset?->definition->target)->toBe(EmailTarget::ADMIN);
});
