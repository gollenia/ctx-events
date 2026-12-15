<?php

declare(strict_types=1);

use Contexis\Events\Booking\Infrastructure\Mapper\BookingMapper;
use Contexis\Events\Booking\Infrastructure\Mapper\CouponSnapshotMapper;
use Contexis\Events\Payment\Domain\Coupon;
use Contexis\Events\Payment\Domain\CouponCode;
use Contexis\Events\Payment\Domain\CouponId;
use Contexis\Events\Payment\Domain\DiscountType;
use Contexis\Events\Shared\Domain\ValueObjects\Currency;
use Contexis\Events\Shared\Domain\ValueObjects\Price;
use Contexis\Events\Shared\Domain\ValueObjects\Status;

it('restores the original coupon terms when a booking is loaded', function () {
    $coupon = new Coupon(new CouponId(7), Status::Published, new CouponCode('TEST'), 'Early bird', DiscountType::PERCENTAGE, 20, null, null, 2, 1, null, false);
    $price = ['bookingPrice' => 10000, 'donationAmount' => 0, 'discountAmount' => 2000, 'finalPrice' => 8000, 'currency' => 'EUR', 'couponSnapshot' => CouponSnapshotMapper::toArray($coupon)];
    $booking = BookingMapper::map([
        'id' => 1, 'uuid' => 'ABCDEF', 'event_id' => 9, 'status' => 1,
        'date' => '2026-03-10 10:00:00', 'gateway' => 'offline',
        'registration' => json_encode(['email' => 'test@example.test', 'first_name' => 'Alex', 'last_name' => 'Example'], JSON_THROW_ON_ERROR),
        'price_summary' => json_encode($price, JSON_THROW_ON_ERROR),
    ]);
    expect($booking->coupon?->id->toInt())->toBe(7)
        ->and($booking->coupon?->getDiscountAmount(Price::from(20000, Currency::fromCode('EUR')))->amountCents)->toBe(4000);
});

it('rejects invalid stored coupon snapshots', function (mixed $snapshot) {
    expect(CouponSnapshotMapper::fromValue($snapshot))->toBeNull();
})->with([[null], [[]], [['id' => 1, 'code' => 'X', 'name' => 'X', 'type' => 'unknown', 'value' => 100, 'global' => false]]]);

it('preserves applied coupon terms through the booking storage representation', function () {
    $process = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/coupon-snapshot-encode.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect($process)->not->toBeFalse();
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    expect(proc_close($process))->toBe(0, $output);
});
