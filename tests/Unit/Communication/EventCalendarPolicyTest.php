<?php

declare(strict_types=1);

use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Communication\Domain\EmailDefinition;
use Contexis\Events\Communication\Domain\Enums\EmailTarget;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;

test('only approved customer confirmations include a calendar for every trigger and target', function (): void {
    foreach (EmailTrigger::cases() as $trigger) {
        foreach (EmailTarget::cases() as $target) {
            foreach (BookingStatus::cases() as $status) {
                $definition = new EmailDefinition('test', $trigger, $target, true, null, null, '', '');
                $expected = $target === EmailTarget::CUSTOMER && $status === BookingStatus::APPROVED
                    && in_array($trigger, [EmailTrigger::BOOKING_CONFIRMED_MANUAL, EmailTrigger::BOOKING_CONFIRMED_ONLINE], true);
                expect($definition->includesEventCalendar($status))->toBe($expected);
            }
        }
    }
});
