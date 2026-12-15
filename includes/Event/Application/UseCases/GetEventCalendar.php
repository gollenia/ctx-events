<?php

declare(strict_types=1);

namespace Contexis\Events\Event\Application\UseCases;

use Contexis\Events\Event\Application\DTOs\EventCalendarCriteria;
use Contexis\Events\Event\Application\DTOs\EventCalendarEntry;
use Contexis\Events\Event\Domain\EventCalendarRepository;
use Contexis\Events\Shared\Domain\ValueObjects\StatusList;
use Contexis\Events\Shared\Domain\ValueObjects\AuthorId;

final class GetEventCalendar
{
	public function __construct(
		private EventCalendarRepository $calendarRepository,
	) {
	}

	/**
	 * @param list<int> $categories
	 * @return list<EventCalendarEntry>
	 */
	public function execute(
		\DateTimeImmutable $startDate,
		\DateTimeImmutable $endDate,
		array $categories = [],
		?int $locationId = null,
		?int $personId = null,
		?StatusList $statuses = null,
		?AuthorId $authorId = null,
	): array {
		$criteria = new EventCalendarCriteria(
			startDate: $startDate,
			endDate: $endDate,
			categories: $categories,
			locationId: $locationId,
			personId: $personId,
			statuses: $statuses,
			authorId: $authorId,
		);

		return $this->calendarRepository->search($criteria);
	}
}
