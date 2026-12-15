<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Infrastructure\Mapper;

use Contexis\Events\Payment\Domain\Coupon;
use Contexis\Events\Payment\Domain\CouponCode;
use Contexis\Events\Payment\Domain\CouponId;
use Contexis\Events\Payment\Domain\DiscountType;
use Contexis\Events\Shared\Domain\ValueObjects\Status;

/** Stores the agreed discount separately from a coupon's later configuration. */
final class CouponSnapshotMapper
{
    /** @return array{id: int, code: string, name: string, type: string, value: int, global: bool} */
    public static function toArray(Coupon $coupon): array
    {
        return [
            'id' => $coupon->id->toInt(),
            'code' => $coupon->getCode()->toString(),
            'name' => $coupon->name,
            'type' => $coupon->getDiscountType()->value,
            'value' => $coupon->value,
            'global' => $coupon->isGlobal,
        ];
    }

    public static function fromValue(mixed $value): ?Coupon
    {
        if (!is_array($value) || !is_int($value['id'] ?? null) || $value['id'] < 1
            || !is_string($value['code'] ?? null) || !is_string($value['name'] ?? null)
            || !is_string($value['type'] ?? null) || !is_int($value['value'] ?? null)
            || $value['value'] < 0 || !is_bool($value['global'] ?? null)) {
            return null;
        }
        $type = DiscountType::tryFrom($value['type']);
        if ($type === null) {
            return null;
        }

        return new Coupon(
            id: new CouponId($value['id']),
            status: Status::Published,
            code: new CouponCode($value['code']),
            name: $value['name'],
            discountType: $type,
            value: $value['value'],
            validFrom: null,
            expiresAt: null,
            usageLimit: null,
            usageCount: null,
            description: null,
            isGlobal: $value['global'],
        );
    }
}
