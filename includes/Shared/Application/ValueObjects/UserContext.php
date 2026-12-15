<?php
declare(strict_types=1);

namespace Contexis\Events\Shared\Application\ValueObjects;

final class UserContext
{
    public function __construct(
        private readonly int $userId = 0,
        private readonly bool $canView = false,
        private readonly bool $canEdit = false,
        private readonly bool $canManageOptions = false,
        private readonly bool $canEditOthers = false,
        private readonly bool $canReadPrivate = false,
    ) {
    }

    public function isAnonymous(): bool
    {
        return $this->userId === 0;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function canEditOthers(): bool
    {
        return $this->canEditOthers;
    }

    public function canReadPrivate(): bool
    {
        return $this->canReadPrivate;
    }

    public function canView(): bool
    {
        return $this->canView;
    }

    public function canEdit(): bool
    {
        return $this->canEdit;
    }

    public function isAdmin(): bool
    {
        return $this->canManageOptions;
    }
}
