<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Infrastructure;

function clean_post_cache(int $id): void
{
    $GLOBALS['booking_writer_cache_cleared'][] = $id;
}
