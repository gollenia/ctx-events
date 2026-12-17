<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Domain\Enums;

enum RegistrationMatch
{
    case NONE;
    case PARTIAL;
    case ALL_REQUESTED;
}
