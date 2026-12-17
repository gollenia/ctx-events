<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\DTOs;

enum ExistingBookingNotice: string
{
    case CHECK_EMAIL = 'check_email';
    case OVERLAP = 'overlap';
}
