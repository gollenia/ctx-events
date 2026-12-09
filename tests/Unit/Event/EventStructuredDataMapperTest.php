<?php

declare(strict_types=1);

use Contexis\Events\Event\Application\DTOs\EventResponse;
use Contexis\Events\Event\Domain\Enums\EventStatus;
use Contexis\Events\Event\Presentation\EventStructuredDataMapper;
use Contexis\Events\Location\Application\LocationDto;
use Contexis\Events\Media\Application\ImageDto;
use Contexis\Events\Shared\Domain\ValueObjects\Address;

function structuredDataEvent(?LocationDto $location): EventResponse
{
    return new EventResponse(
        id: 12,
        name: 'Sommerfreizeit',
        description: null,
        audience: null,
        status: EventStatus::Published,
        startDate: new DateTimeImmutable('2027-07-12T09:00:00+02:00'),
        endDate: new DateTimeImmutable('2027-07-16T16:00:00+02:00'),
        bookingSummary: null,
        locationDto: $location,
        imageDto: new ImageDto(1, 'https://example.test/image.jpg', null, null, null, null),
    );
}

it('maps public event details and a physical address to event structured data', function (): void {
    $location = new LocationDto(1, 'Freizeithaus', new Address('Seestraße 1', 'Wien', null, null, '1010', 'AT'), null, null, null);
    $result = (new EventStructuredDataMapper())->map(structuredDataEvent($location), 'https://example.test/events/freizeit/');

    expect($result)->toMatchArray([
        '@context' => 'https://schema.org',
        '@type' => 'Event',
        '@id' => 'https://example.test/events/freizeit/#event',
        'name' => 'Sommerfreizeit',
        'startDate' => '2027-07-12T09:00:00+02:00',
        'endDate' => '2027-07-16T16:00:00+02:00',
        'image' => 'https://example.test/image.jpg',
        'location' => ['@type' => 'Place', 'name' => 'Freizeithaus', 'address' => [
            '@type' => 'PostalAddress', 'streetAddress' => 'Seestraße 1', 'addressLocality' => 'Wien', 'postalCode' => '1010', 'addressCountry' => 'AT',
        ]],
    ]);
});

it('omits markup when the event has no usable venue or address', function (): void {
    $mapper = new EventStructuredDataMapper();
    $location = new LocationDto(1, 'Freizeithaus', new Address(null, null, null, null, null, null), null, null, null);

    expect($mapper->map(structuredDataEvent(null), 'https://example.test/event/'))->toBeNull()
        ->and($mapper->map(structuredDataEvent($location), 'https://example.test/event/'))->toBeNull()
        ->and($mapper->map(structuredDataEvent(new LocationDto(2, 'Ort', null, null, null, null)), 'https://example.test/event/'))->toBeNull();
});
