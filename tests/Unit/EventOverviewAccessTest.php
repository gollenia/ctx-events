<?php

declare(strict_types=1);

use Contexis\Events\Event\Presentation\EventOverviewAccess;
use Contexis\Events\Shared\Application\ValueObjects\UserContext;

it('restricts event visibility to the allowed author and statuses', function (
    UserContext $user,
    bool $management,
    string $scope,
    ?int $authorId,
    array $statuses,
) {
    $access = EventOverviewAccess::forRequest($user, $management, $scope);
    expect($access->authorId?->toInt())->toBe($authorId)
        ->and($access->statuses(['draft', 'pending', 'cancelled'])->toArray())->toBe($statuses);
})->with([
    'anonymous cannot request drafts' => [new UserContext(), true, 'mine', null, ['publish']],
    'subscriber cannot request drafts' => [new UserContext(11, true), true, 'mine', null, ['publish']],
    'author defaults to own' => [new UserContext(12, true, true), true, 'default', 12, ['draft', 'pending', 'cancelled']],
    'author can browse published events' => [new UserContext(12, true, true), true, 'all', null, ['publish']],
    'public frontend stays public for author' => [new UserContext(12, true, true), false, 'mine', null, ['publish']],
    'editor can browse all events' => [new UserContext(13, true, true, false, true), true, 'default', null, ['draft', 'pending', 'cancelled']],
    'editor can select own events' => [new UserContext(13, true, true, false, true), true, 'mine', 13, ['draft', 'pending', 'cancelled']],
    'administrator can browse all events' => [new UserContext(14, true, true, true, true), true, 'all', null, ['draft', 'pending', 'cancelled']],
]);
