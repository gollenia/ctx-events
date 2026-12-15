<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Infrastructure\DbBookingRepository;
use Contexis\Events\Booking\Infrastructure\Mapper\BookingMapper;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Payment\Domain\Coupon;
use Contexis\Events\Payment\Domain\CouponCode;
use Contexis\Events\Payment\Domain\CouponId;
use Contexis\Events\Payment\Domain\DiscountType;
use Contexis\Events\Shared\Domain\ValueObjects\Status;
use Tests\Support\FakeMailBookingFactory;

function wp_json_encode(mixed $value): string|false { return json_encode($value); }

$coupon = new Coupon(new CouponId(7), Status::Published, new CouponCode('TEST'), 'Early bird', DiscountType::PERCENTAGE, 20, null, null, 2, 1, null, false);
$base = FakeMailBookingFactory::create(EventId::from(9));
$booking = Booking::createPending($base->reference, $base->email, $base->name, $base->bookingTime, $base->eventId, $base->registration, $base->attendees, $base->priceSummary, 'offline', $coupon);
$reflection = new ReflectionClass(DbBookingRepository::class);
$repository = $reflection->newInstanceWithoutConstructor();
$encoded = $reflection->getMethod('encodePriceSummary')->invoke($repository, $booking);
$restored = BookingMapper::map([
    'id' => 1, 'uuid' => $booking->reference->toString(), 'event_id' => 9, 'status' => 1,
    'date' => '2026-03-10 10:00:00', 'gateway' => 'offline',
    'registration' => json_encode($booking->registration->all(), JSON_THROW_ON_ERROR),
    'price_summary' => $encoded,
]);
if ($restored->coupon?->id->toInt() !== 7 || $restored->coupon?->value !== 20 || $restored->coupon?->getCode()->toString() !== 'TEST') {
    throw new RuntimeException('Coupon terms were not preserved through storage.');
}
