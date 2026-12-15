<?php

declare(strict_types=1);

namespace Contexis\Events\Event\Presentation;

use Contexis\Events\Shared\Application\ValueObjects\UserContext;
use Contexis\Events\Shared\Domain\ValueObjects\AuthorId;
use Contexis\Events\Shared\Domain\ValueObjects\StatusList;

/** Translates the requested overview into the event visibility allowed to the user. */
final readonly class EventOverviewAccess
{
    private function __construct(
        public ?AuthorId $authorId,
        public bool $canViewNonPublic,
    ) {
    }

    public static function forRequest(UserContext $user, bool $isManagementView, string $authorScope): self
    {
        if (!$isManagementView || !$user->canEdit() || $user->isAnonymous()) {
            return new self(null, $user->isAdmin());
        }

        $ownOnly = $authorScope === 'mine' || ($authorScope !== 'all' && !$user->canEditOthers());
        $authorId = $ownOnly ? new AuthorId($user->userId()) : null;

        return new self($authorId, $ownOnly || $user->canEditOthers() || $user->isAdmin());
    }

    /** @param list<string>|null $requested */
    public function statuses(?array $requested): StatusList
    {
        if (!$this->canViewNonPublic) {
            return StatusList::public();
        }

        return $requested !== null ? StatusList::fromStrings($requested) : StatusList::defaultAdmin();
    }
}
