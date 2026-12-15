<?php

declare(strict_types=1);

namespace Contexis\Events\Payment\Domain;

use Contexis\Events\Event\Domain\Event;
use DateTimeImmutable;

final class CouponEligibility
{
    public function assertApplicable(Coupon $coupon, Event $event, DateTimeImmutable $now): void
    {
        if (!$event->allowsCoupons()) {
            throw new \DomainException('This event does not accept coupons.');
        }

        if (!$coupon->isGlobal && !($event->eventCoupons?->isAllowed($coupon->id) ?? false)) {
            throw new \DomainException('Coupon is not valid for this event.');
        }

        if (!$coupon->isUsableAt($now)) {
            throw new \DomainException('Coupon is not valid or has expired.');
        }
    }
}
