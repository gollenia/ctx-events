<?php

declare(strict_types=1);

use Contexis\Events\Booking\Application\DTOs\BookingListRequest;
use Contexis\Events\Booking\Infrastructure\DbBookingRepository;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Shared\Domain\ValueObjects\AuthorId;
use Contexis\Events\Shared\Infrastructure\Contracts\Database;

it('applies ownership to booking rows and status counts even when a different event is requested', function () {
    $db = Mockery::mock(Database::class);
    $db->shouldReceive('getPrefix')->andReturn('wp_');
    $class = new ReflectionClass(DbBookingRepository::class);
    $repository = $class->newInstanceWithoutConstructor();
    $class->getProperty('db')->setValue($repository, $db);
    $query = new BookingListRequest(eventId: EventId::from(999), status: [1], authorId: new AuthorId(12));

    foreach (['buildWhereClause', 'buildStatusCountWhereClause'] as $method) {
        [$sql, $params] = $class->getMethod($method)->invoke($repository, $query);
        expect($sql)->toContain('owned_event.ID = b.event_id', 'owned_event.post_author = %d', 'b.event_id = %d')
            ->and(array_slice($params, 0, 3))->toBe(['ctx-event', 12, 999]);
    }
});
