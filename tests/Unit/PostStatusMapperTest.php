<?php

declare(strict_types=1);

use Contexis\Events\Shared\Domain\ValueObjects\Status;
use Contexis\Events\Shared\Infrastructure\Wordpress\PostStatusMapper;

test('all supported post statuses round trip', function (Status $status): void {
    expect(PostStatusMapper::fromPost(PostStatusMapper::toPost($status)))->toBe($status);
})->with(Status::cases());
