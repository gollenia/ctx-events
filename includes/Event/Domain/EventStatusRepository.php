<?php
declare(strict_types=1);

namespace Contexis\Events\Event\Domain;

use Contexis\Events\Event\Domain\ValueObjects\EventStatusCounts;
use Contexis\Events\Shared\Domain\ValueObjects\AuthorId;

interface EventStatusRepository
{
    public function saveStatus(Event $event): void;

    public function getCountsByStatus(?AuthorId $authorId = null): EventStatusCounts;
}
