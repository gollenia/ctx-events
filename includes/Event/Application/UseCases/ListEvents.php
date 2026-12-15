<?php
declare(strict_types=1);

namespace Contexis\Events\Event\Application\UseCases;

use Contexis\Events\Event\Application\DTOs\EventCriteria;
use Contexis\Events\Event\Application\DTOs\EventResponseCollection;
use Contexis\Events\Event\Application\DTOs\EventIncludeRequest;
use Contexis\Events\Event\Application\Service\EventResponseAssembler;
use Contexis\Events\Event\Domain\EventRepository;
use Contexis\Events\Event\Domain\EventStatusRepository;
use Contexis\Events\Event\Domain\ValueObjects\EventStatusCounts;
use Contexis\Events\Shared\Application\ValueObjects\UserContext;

final class ListEvents
{
    public function __construct(
        private EventRepository $eventRepository,
		private EventStatusRepository $eventStatusRepository,
		private EventResponseAssembler $eventResponseAssembler,
    ) {
    }

    public function execute(EventCriteria $criteria, EventIncludeRequest $includes, UserContext $context): EventResponseCollection
    {
		$events = $this->eventRepository->search($criteria);
		$eventListDto = $this->eventResponseAssembler->mapEventCollection($events, $includes, $context)->withPagination($events->pagination());

		$statusCounts = $criteria->authorId === null
            ? $this->eventStatusRepository->getCountsByStatus()
            : $this->eventStatusRepository->getCountsByStatus($criteria->authorId);
		$ownCounts = $criteria->authorId !== null && $criteria->authorId->toInt() === $context->userId() && $context->canEdit();
		if (!$context->isAdmin() && !$context->canEditOthers() && !$ownCounts) {
			$statusCounts = new EventStatusCounts(publish: $statusCounts->publish);
		} elseif (!$context->isAdmin() && !$ownCounts && !$context->canReadPrivate()) {
			$counts = $statusCounts->toArray();
			$counts['private'] = 0;
			$statusCounts = EventStatusCounts::fromArray($counts);
		}

		return $eventListDto->withStatusCounts($statusCounts);
    }
}
