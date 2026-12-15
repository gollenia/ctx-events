<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Infrastructure\Wordpress;

use Contexis\Events\Booking\Application\UseCases\ResolveBookingPaymentLink;
use Contexis\Events\Booking\Presentation\BookingPaymentLink;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\ValueObjects\BookingStatus;
use Contexis\Events\Shared\Infrastructure\Contracts\Registrar;

final class BookingPaymentLinkRedirect implements Registrar
{
    public function __construct(
        private readonly ResolveBookingPaymentLink $resolveBookingPaymentLink,
        private readonly BookingRepository $bookings,
    ) {
    }

    public function hook(): void
    {
        add_action('template_redirect', [$this, 'handleRedirect']);
    }

    public function handleRedirect(): void
    {
        $reference = isset($_GET[BookingPaymentLink::QUERY_VAR])
            ? sanitize_text_field((string) $_GET[BookingPaymentLink::QUERY_VAR])
            : null;

        if (!is_string($reference) || trim($reference) === '') {
            return;
        }

        $signature = $_GET[BookingPaymentLink::SIGNATURE_QUERY_VAR] ?? null;
        if ($signature !== null) {
            if (!is_string($signature) || !hash_equals(BookingPaymentLink::signature($reference), $signature)) {
                wp_die(esc_html__('Payment link unavailable', 'ctx-events'), '', ['response' => 403]);
            }

            nocache_headers();
            $booking = $this->bookings->findByReference($reference);
            if ($booking === null || $booking->status === BookingStatus::CANCELED) {
                wp_die(esc_html__('Payment link unavailable', 'ctx-events'), '', ['response' => 404]);
            }
            if ($booking->status === BookingStatus::APPROVED) {
                wp_die(esc_html__('Your booking is confirmed', 'ctx-events'), '', ['response' => 200]);
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                $message = '<form method="post" action="' . esc_url(BookingPaymentLink::signedForReference($reference)) . '">'
                    . '<p>' . esc_html($reference) . '</p>'
                    . '<button type="submit">' . esc_html__('Retry payment', 'ctx-events') . '</button></form>';
                wp_die($message, esc_html__('Payment', 'ctx-events'), ['response' => 200]);
            }
        }

        try {
            $transaction = $this->resolveBookingPaymentLink->execute($reference, allowRenewal: $signature !== null);

            if ($transaction->checkoutUrl === null) {
                throw new \DomainException('No checkout URL is available for this booking.');
            }

            wp_redirect($transaction->checkoutUrl->toString(), 302);
            exit;
        } catch (\DomainException|\RuntimeException $exception) {
            status_header(422);
            wp_die(
                esc_html(match ($exception->getMessage()) {
                    'The booked places are no longer available.' => __('The booked places are no longer available.', 'ctx-events'),
                    'The previous payment is still being processed.' => __('The previous payment is still being processed.', 'ctx-events'),
                    'The payment reservation has ended.' => __('The payment reservation has ended.', 'ctx-events'),
                    default => __('Payment link unavailable', 'ctx-events'),
                }),
                esc_html__('Payment link unavailable', 'ctx-events'),
                ['response' => 422],
            );
        }
    }
}
