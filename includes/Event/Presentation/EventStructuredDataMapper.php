<?php

declare(strict_types=1);

namespace Contexis\Events\Event\Presentation;

use Contexis\Events\Event\Application\DTOs\EventResponse;

final class EventStructuredDataMapper
{
    /** @return array<string, mixed>|null */
    public function map(EventResponse $event, string $url): ?array
    {
        $location = $event->locationDto;
        if (trim($event->name) === '' || $event->startDate->getTimestamp() <= 0 || $location === null || trim($location->name) === '' || $location->address === null || $location->address->isEmpty()) {
            return null;
        }

        $address = array_filter([
            'streetAddress' => $location->address->streetAddress,
            'addressLocality' => $location->address->addressLocality,
            'addressRegion' => $location->address->addressRegion,
            'postalCode' => $location->address->postalCode,
            'addressCountry' => $location->address->addressCountry,
        ], static fn (?string $value): bool => $value !== null && trim($value) !== '');

        if ($address === []) {
            return null;
        }

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            '@id' => $url . '#event',
            'url' => $url,
            'name' => $event->name,
            'startDate' => $event->startDate->format(DATE_ATOM),
            'location' => [
                '@type' => 'Place',
                'name' => $location->name,
                'address' => ['@type' => 'PostalAddress', ...$address],
            ],
        ];

        if ($event->endDate >= $event->startDate) {
            $data['endDate'] = $event->endDate->format(DATE_ATOM);
        }
        if ($event->description !== null && trim($event->description) !== '') {
            $data['description'] = trim(wp_strip_all_tags($event->description, true));
        }
        if ($event->imageDto?->url) {
            $data['image'] = $event->imageDto->url;
        }

        return $data;
    }
}
