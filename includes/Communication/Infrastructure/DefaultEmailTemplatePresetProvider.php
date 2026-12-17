<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Contexis\Events\Communication\Application\Contracts\EmailTemplatePresetProvider;
use Contexis\Events\Communication\Domain\EmailTemplatePreset;
use Contexis\Events\Communication\Domain\EmailTemplatePresetCollection;
use Contexis\Events\Communication\Domain\Enums\EmailTarget;
use Contexis\Events\Communication\Domain\Enums\EmailTemplateKey;
use Contexis\Events\Communication\Domain\Enums\EmailTrigger;

if (!function_exists(__NAMESPACE__ . '\\__')) {
    function __(string $text, string $domain = 'default'): string
    {
        return function_exists('__') ? \__($text, $domain) : $text;
    }
}

final readonly class DefaultEmailTemplatePresetProvider implements EmailTemplatePresetProvider
{
    public function all(): EmailTemplatePresetCollection
    {
        return EmailTemplatePresetCollection::from(
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_PENDING_MANUAL,
                label: __('Booking pending manual', 'ctx-events'),
                description: __('Sent to participants when a booking was received but still requires manual confirmation or offline payment.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_PENDING_MANUAL,
                target: EmailTarget::CUSTOMER,
                subject: __('We received your booking', 'ctx-events'),
                body: __('Your booking has been received and is currently awaiting manual confirmation.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_CREATED_ONLINE,
                label: __('Booking created online', 'ctx-events'),
                description: __('Sent to participants when an online payment booking has been started.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_CREATED_ONLINE,
                target: EmailTarget::CUSTOMER,
                subject: __('Your booking was created', 'ctx-events'),
                body: __('Your booking was created and the online payment process has started.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_PAYMENT_LINK,
                label: __('Payment link', 'ctx-events'),
                description: __('Sent to participants when an administrator sends a payment link for an unpaid online booking.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_PAYMENT_LINK,
                target: EmailTarget::CUSTOMER,
                subject: __('Complete your payment', 'ctx-events'),
                body: $this->paymentRetryBody(__('Please use the payment link below to complete your booking.', 'ctx-events')),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_CONFIRMED_MANUAL,
                label: __('Booking confirmed manually', 'ctx-events'),
                description: __('Sent to participants when a booking was manually confirmed.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_CONFIRMED_MANUAL,
                target: EmailTarget::CUSTOMER,
                subject: __('Your booking is confirmed', 'ctx-events'),
                body: __('Your booking has been confirmed. We look forward to seeing you.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_CONFIRMED_ONLINE,
                label: __('Booking confirmed online', 'ctx-events'),
                description: __('Sent to participants when an online payment completed successfully.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_CONFIRMED_ONLINE,
                target: EmailTarget::CUSTOMER,
                subject: __('Your booking is confirmed', 'ctx-events'),
                body: __('Your online payment was successful and your booking is now confirmed.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_OFFLINE_EXPIRING,
                label: __('Offline payment expiring', 'ctx-events'),
                description: __('Reminder that an offline payment must be completed soon.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_OFFLINE_EXPIRING,
                target: EmailTarget::CUSTOMER,
                subject: __('Your booking is about to expire', 'ctx-events'),
                body: __('Please complete your payment soon or the reserved spaces may be released.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_OFFLINE_EXPIRED,
                label: __('Offline payment expired', 'ctx-events'),
                description: __('Sent when an unpaid offline booking expired and the spaces were released.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_OFFLINE_EXPIRED,
                target: EmailTarget::CUSTOMER,
                subject: __('Your booking has expired', 'ctx-events'),
                body: __('Your booking expired because the offline payment was not completed in time.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_PAYMENT_FAILED,
                label: __('Payment failed', 'ctx-events'),
                description: __('Sent to participants when an online payment failed.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_PAYMENT_FAILED,
                target: EmailTarget::CUSTOMER,
                subject: __('Your payment failed', 'ctx-events'),
                body: $this->paymentRetryBody(__('Unfortunately, your online payment could not be completed.', 'ctx-events')),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_DENIED,
                label: __('Booking denied', 'ctx-events'),
                description: __('Sent to participants when a booking was denied.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_DENIED,
                target: EmailTarget::CUSTOMER,
                subject: __('Your booking was denied', 'ctx-events'),
                body: __('Unfortunately, your booking could not be accepted.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::BOOKING_CANCELLED,
                label: __('Booking cancelled', 'ctx-events'),
                description: __('Sent to participants when a booking was cancelled.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_CANCELLED,
                target: EmailTarget::CUSTOMER,
                subject: __('Your booking was cancelled', 'ctx-events'),
                body: __('Your booking has been cancelled.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::TICKET_CANCELLED,
                label: __('Ticket cancelled', 'ctx-events'),
                description: __('Sent to participants when a single attendee ticket in a booking was cancelled.', 'ctx-events'),
                trigger: EmailTrigger::TICKET_CANCELLED,
                target: EmailTarget::CUSTOMER,
                subject: __('A ticket in your booking was cancelled', 'ctx-events'),
                body: json_encode([
                    'type' => 'doc',
                    'content' => [
                        ['type' => 'paragraph', 'content' => [[
                            'type' => 'text',
                            'text' => __('A ticket in your booking has been cancelled.', 'ctx-events'),
                        ]]],
                        ['type' => 'attendeeTable'],
                    ],
                ], JSON_THROW_ON_ERROR),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::TICKET_ADDED,
                label: __('Ticket added', 'ctx-events'),
                description: __('Sent to the customer when a ticket is added to an open booking.', 'ctx-events'),
                trigger: EmailTrigger::TICKET_ADDED,
                target: EmailTarget::CUSTOMER,
                subject: __('A ticket was added to your booking', 'ctx-events'),
                body: $this->ticketAddedBody(),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::ADMIN_BOOKING_PENDING_MANUAL,
                label: __('Admin: booking pending manual', 'ctx-events'),
                description: __('Sent to admins when a new booking needs manual handling.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_PENDING_MANUAL,
                target: EmailTarget::ADMIN,
                subject: __('A booking needs manual confirmation', 'ctx-events'),
                body: __('A new booking was received and requires manual confirmation or offline payment handling.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::ADMIN_BOOKING_CONFIRMED_MANUAL,
                label: __('Admin: booking confirmed manually', 'ctx-events'),
                description: __('Sent to admins when a booking is manually confirmed.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_CONFIRMED_MANUAL,
                target: EmailTarget::ADMIN,
                subject: __('A booking was confirmed manually', 'ctx-events'),
                body: __('Booking {{booking.reference}} for {{event.name}} was confirmed manually.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::ADMIN_BOOKING_CREATED_ONLINE,
                label: __('Admin: booking created online', 'ctx-events'),
                description: __('Sent to admins when a new online booking was created.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_CREATED_ONLINE,
                target: EmailTarget::ADMIN,
                subject: __('A new online booking was created', 'ctx-events'),
                body: __('A new booking with online payment was created.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::ADMIN_BOOKING_CONFIRMED_ONLINE,
                label: __('Admin: online payment successful', 'ctx-events'),
                description: __('Sent to admins when an online booking is paid in full.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_CONFIRMED_ONLINE,
                target: EmailTarget::ADMIN,
                subject: __('Payment received for booking {{booking.reference}}', 'ctx-events'),
                body: __('The booking {{booking.reference}} for {{event.name}} by {{booking.first_name}} {{booking.last_name}} is fully paid. Booking total: {{booking.price}}.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::ADMIN_BOOKING_PAYMENT_FAILED,
                label: __('Admin: online payment failed', 'ctx-events'),
                description: __('Sent to admins when an online booking expires with an outstanding balance.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_PAYMENT_FAILED,
                target: EmailTarget::ADMIN,
                subject: __('Payment failed for booking {{booking.reference}}', 'ctx-events'),
                body: __('The booking {{booking.reference}} for {{event.name}} by {{booking.first_name}} {{booking.last_name}} expired before payment was complete. Amount still due: {{booking.amount_due}}.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::ADMIN_BOOKING_DENIED,
                label: __('Admin: booking denied', 'ctx-events'),
                description: __('Sent to admins when a booking is denied.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_DENIED,
                target: EmailTarget::ADMIN,
                subject: __('A booking was denied', 'ctx-events'),
                body: __('Booking {{booking.reference}} for {{event.name}} was denied.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::ADMIN_BOOKING_CANCELLED,
                label: __('Admin: booking cancelled', 'ctx-events'),
                description: __('Sent to admins when a booking is cancelled.', 'ctx-events'),
                trigger: EmailTrigger::BOOKING_CANCELLED,
                target: EmailTarget::ADMIN,
                subject: __('A booking was cancelled', 'ctx-events'),
                body: __('Booking {{booking.reference}} for {{event.name}} was cancelled.', 'ctx-events'),
            ),
            EmailTemplatePreset::create(
                key: EmailTemplateKey::RESPONSIBLE_BOOKING_CREATED,
                label: __('Responsible: booking created', 'ctx-events'),
                description: __('Sent to the responsible person when a new booking is created.', 'ctx-events'),
                trigger: EmailTrigger::RESPONSIBLE_BOOKING_CREATED,
                target: EmailTarget::EVENT_CONTACT,
                subject: __('A new booking was received', 'ctx-events'),
                body: __('A new booking was received for {{event.name}}.', 'ctx-events'),
            ),
        );
    }

    private function ticketAddedBody(): string
    {
        $paragraphs = [
            __('A ticket was added to your booking {{booking.reference}} for {{event.name}}.', 'ctx-events'),
            __('New booking total: {{booking.price}}', 'ctx-events'),
            __('Amount still due: {{booking.amount_due}}', 'ctx-events'),
        ];
        $content = array_map(static fn (string $text): array => [
            'type' => 'paragraph',
            'content' => [['type' => 'text', 'text' => $text]],
        ], $paragraphs);
        $content[] = ['type' => 'attendeeTable'];
        $content[] = ['type' => 'paymentInformation'];

        return json_encode(['type' => 'doc', 'content' => $content], JSON_THROW_ON_ERROR);
    }

    private function paymentRetryBody(string $message): string
    {
        return json_encode([
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $message]]],
                ['type' => 'paymentRetry'],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    public function find(EmailTemplateKey $key): ?EmailTemplatePreset
    {
        return $this->all()->findByKey($key);
    }

}
