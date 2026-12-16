<?php

declare(strict_types=1);

namespace Contexis\Events\Payment\Infrastructure\Gateways\Mollie;

use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\Enums\AttendeeStatus;

final class MolliePaymentDescription
{
    private const MAX_LENGTH = 255;
    private const SEPARATOR = ' – ';

    public static function forBooking(Booking $booking): string
    {
        $title = self::clean((string) get_post_field('post_title', $booking->eventId->toInt(), 'raw'));
        if ($title === '') {
            $title = __('Event', 'ctx-events');
        }
        $name = self::clean($booking->name->toString());
        $tickets = 0;
        foreach ($booking->attendees as $attendee) {
            if ($attendee->status !== AttendeeStatus::CANCELLED) {
                ++$tickets;
            }
        }
        $ticketLabel = sprintf('%d %s', $tickets, _n('Ticket', 'Tickets', $tickets, 'ctx-events'));
        $reference = '#' . $booking->reference->toString();
        $fixed = self::length($ticketLabel) + self::length($reference) + 2 * self::length(self::SEPARATOR);
        if ($name !== '') {
            $fixed += self::length(self::SEPARATOR);
        }
        $budget = max(0, self::MAX_LENGTH - $fixed);
        $titleLength = self::length($title);
        $nameLength = self::length($name);
        if ($titleLength + $nameLength > $budget) {
            $titleBudget = min($titleLength, max((int) ceil($budget / 2), $budget - $nameLength));
            $title = self::shorten($title, $titleBudget);
            $name = self::shorten($name, $budget - $titleBudget);
        }

        return implode(self::SEPARATOR, array_filter([$title, $ticketLabel, $name, $reference], static fn (string $part): bool => $part !== ''));
    }

    private static function clean(string $value): string
    {
        $value = html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[\p{C}\s]+/u', ' ', $value) ?? '');
    }

    private static function length(string $value): int
    {
        return preg_match_all('/./us', $value);
    }

    private static function shorten(string $value, int $limit): string
    {
        if (self::length($value) <= $limit) {
            return $value;
        }
        if ($limit <= 1) {
            return $limit === 1 ? '…' : '';
        }
        preg_match('/^.{0,' . ($limit - 1) . '}/us', $value, $matches);
        return rtrim($matches[0] ?? '') . '…';
    }
}
