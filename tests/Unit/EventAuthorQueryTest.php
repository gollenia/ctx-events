<?php

declare(strict_types=1);

use Contexis\Events\Event\Application\DTOs\EventCalendarCriteria;
use Contexis\Events\Event\Domain\OccurrenceCriteria;
use Contexis\Events\Event\Domain\ValueObjects\EventFilters;
use Contexis\Events\Event\Domain\ValueObjects\EventStatusList;
use Contexis\Events\Event\Domain\ValueObjects\OccurrenceWindow;
use Contexis\Events\Event\Infrastructure\WpEventQueryBuilder;
use Contexis\Events\Event\Infrastructure\WpRecurringEventQueryBuilder;
use Contexis\Events\Shared\Domain\ValueObjects\AuthorId;

it('applies the author restriction to calendar and recurring event queries', function () {
    $start = new DateTimeImmutable('2026-01-01');
    $end = new DateTimeImmutable('2026-02-01');
    $author = new AuthorId(42);
    $calendar = WpEventQueryBuilder::fromCalendarCriteria(new EventCalendarCriteria($start, $end, authorId: $author))->getArgs();
    $series = WpRecurringEventQueryBuilder::fromCriteria(new OccurrenceCriteria(
        new OccurrenceWindow($start, $end), EventFilters::empty(), EventStatusList::public(), authorId: $author,
    ))->getArgs();

    expect($calendar['author'])->toBe(42)
        ->and($series['author'])->toBe(42)
        ->and($calendar['perm'])->toBe('readable')
        ->and($series['perm'])->toBe('readable');
});

it('counts only the selected author events by status', function () {
    $db = Mockery::mock(\Contexis\Events\Shared\Infrastructure\Contracts\Database::class);
    $db->shouldReceive('getPrefix')->once()->andReturn('wp_');
    $db->shouldReceive('prepare')->once()
        ->with(Mockery::on(fn (string $sql): bool => str_contains($sql, 'post_author = %d') && str_contains($sql, 'GROUP BY post_status')), 'ctx-event', 42)
        ->andReturn('prepared-query');
    $db->shouldReceive('getResults')->once()
        ->with('prepared-query', \Contexis\Events\Shared\Infrastructure\Enums\DatabaseOutput::ARRAY_ASSOC)
        ->andReturn([
            ['post_status' => 'publish', 'total' => '3'],
            ['post_status' => 'draft', 'total' => '2'],
        ]);
    $repository = new \Contexis\Events\Event\Infrastructure\WpEventRepository(
        new \Contexis\Events\Event\Infrastructure\Mappers\EventMapper(),
        new \Contexis\Events\Event\Infrastructure\EventDuplicatePost(),
        $db,
    );
    $counts = $repository->getCountsByStatus(new AuthorId(42));

    expect($counts->publish)->toBe(3)->and($counts->draft)->toBe(2)->and($counts->private)->toBe(0);
});
