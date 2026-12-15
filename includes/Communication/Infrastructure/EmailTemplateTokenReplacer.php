<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Contexis\Events\Communication\Application\DTOs\TriggeredEmailContext;
use Contexis\Events\Shared\Domain\ValueObjects\Price;

final class EmailTemplateTokenReplacer implements \Contexis\Events\Communication\Application\Contracts\EmailTokenReplacer
{
    public function replace(string $content, TriggeredEmailContext $context): string
    {
        return strtr($content, $this->replacements($context, false));
    }

    public function replaceText(string $content, TriggeredEmailContext $context): string
    {
        return $this->replace($content, $context);
    }

    public function replaceHtml(string $content, TriggeredEmailContext $context): string
    {
        return strtr($content, $this->replacements($context, true));
    }

    public function renderLocationWithAddress(TriggeredEmailContext $context): string
    {
        $address = $context->eventLocationAddress;
        $city = trim(($address->postalCode ?? '') . ' ' . ($address->addressLocality ?? ''));
        $lines = [
            $context->eventLocationName,
            $address?->streetAddress,
            $address?->extendedAddress,
            $city,
            $address?->addressRegion,
            $address?->addressCountry,
        ];

        return implode('<br>', array_filter(array_map(
            static fn (?string $line): string => htmlspecialchars(trim($line ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $lines,
        ), static fn (string $line): bool => $line !== ''));
    }

    /**
     * @return array<string, string>
     */
    private function replacements(TriggeredEmailContext $context, bool $escapeHtml): array
    {
        $replace = static fn (?string $value): string => $escapeHtml
            ? htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            : ($value ?? '');

        return [
            '{{booking.reference}}' => $replace($context->booking->reference->toString()),
            '{{booking.email}}' => $replace($context->booking->email->toString()),
            '{{booking.first_name}}' => $replace($context->booking->name->firstName),
            '{{booking.last_name}}' => $replace($context->booking->name->lastName),
            '{{booking.amount_due}}' => $replace($this->formatPrice($context->amountDue())),
            '{{booking.price}}' => $replace($this->formatPrice($context->booking->priceSummary->finalPrice)),
            '{{booking.cancellation_reason}}' => $replace($context->cancellationReason),
            '{{event.name}}' => $replace($context->event->name),
            '{{event.start}}' => $replace($this->formatEventDate($context->event->startDate)),
            '{{event.end}}' => $replace($this->formatEventDate($context->event->endDate)),
            '{{event.location}}' => $replace($context->eventLocationName),
            '{{event.speaker}}' => $replace($context->eventSpeakerName),
        ];
    }

    private function formatEventDate(\DateTimeImmutable $date): string
    {
        if (!function_exists('wp_date') || !function_exists('get_option')) {
            return $date->format('Y-m-d H:i');
        }

        $format = trim((string) get_option('date_format', 'Y-m-d') . ' ' . (string) get_option('time_format', 'H:i'));

        $formatted = wp_date($format, $date->getTimestamp(), $date->getTimezone());

        return $formatted === false ? $date->format($format) : $formatted;
    }

    private function formatPrice(Price $price): string
    {
        $amount = number_format($price->toFloat(), 2, '.', '');

        return match ($price->currency->toString()) {
            'EUR' => $amount . ' EUR',
            default => $amount . ' ' . $price->currency->toString(),
        };
    }
}
