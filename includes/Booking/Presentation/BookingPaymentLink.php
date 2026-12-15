<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Presentation;

final class BookingPaymentLink
{
    public const QUERY_VAR = 'ctx_events_booking_payment';

    public static function forReference(string $reference): string
    {
        return add_query_arg(
            self::QUERY_VAR,
            $reference,
            site_url('/'),
        );
    }
    public const SIGNATURE_QUERY_VAR = 'ctx_events_payment_signature';

    public static function signedForReference(string $reference): string
    {
        return add_query_arg(self::SIGNATURE_QUERY_VAR, self::signature($reference), self::forReference($reference));
    }

    public static function signature(string $reference): string
    {
        return hash_hmac('sha256', 'ctx-events-payment:' . $reference, wp_salt('auth'));
    }
}
