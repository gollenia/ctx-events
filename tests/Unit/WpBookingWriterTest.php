<?php

declare(strict_types=1);

use Contexis\Events\Booking\Domain\AttendeeRepository;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;
use Contexis\Events\Booking\Infrastructure\WpBookingWriter;
use Contexis\Events\Event\Domain\EventRepository;
use Contexis\Events\Event\Domain\ValueObjects\EventCoupons;
use Contexis\Events\Payment\Domain\Coupon;
use Contexis\Events\Payment\Domain\CouponCode;
use Contexis\Events\Payment\Domain\CouponEligibility;
use Contexis\Events\Payment\Domain\CouponId;
use Contexis\Events\Payment\Domain\CouponRepository;
use Contexis\Events\Payment\Domain\DiscountType;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Domain\ValueObjects\Status;
use Contexis\Events\Shared\Infrastructure\Contracts\Database;
use Contexis\Events\Shared\Infrastructure\Enums\DatabaseOutput;
use Tests\Support\FakeEventFactory;
use Tests\Support\FakeMailBookingFactory;

require_once dirname(__DIR__) . '/Support/WpBookingWriterFunctions.php';

function writerCoupon(int $used): Coupon
{
    return new Coupon(new CouponId(44), Status::Published, new CouponCode('TEST'), 'Coupon', DiscountType::PERCENTAGE, 100, null, null, 2, $used, null, true);
}

function writerBooking(\Contexis\Events\Event\Domain\Event $event, Coupon $coupon): Booking
{
    $booking = FakeMailBookingFactory::create($event->id);
    return Booking::createPending(
        $booking->reference, $booking->email, $booking->name, $booking->bookingTime,
        $event->id, $booking->registration, $booking->attendees, $booking->priceSummary, 'offline', $coupon,
    );
}

function writerFixture(Coupon $current, bool $saveFails = false, bool $counterExists = true): array
{
    $event = FakeEventFactory::create(44);
    $original = writerCoupon(1);
    $booking = writerBooking($event, $original);
    $db = Mockery::mock(Database::class);
    $db->allows('getPrefix')->andReturn('wp_');
    $db->allows('prepare')->andReturnUsing(static fn (string $sql): string => $sql);
    $db->allows('getResults')->andReturn([
        ['Name' => 'wp_posts', 'Engine' => 'InnoDB'],
        ['Name' => 'wp_postmeta', 'Engine' => 'InnoDB'],
        ['Name' => 'wp_ctx_event_bookings', 'Engine' => 'InnoDB'],
        ['Name' => 'wp_ctx_event_attendees', 'Engine' => 'InnoDB'],
    ]);
    $db->allows('getVar')->andReturn('44');
    $db->allows('getRow')->andReturn($counterExists ? ['meta_id' => 42, 'meta_value' => '1'] : null);
    $db->expects('query')->with('START TRANSACTION')->once()->andReturn(0);
    $db->expects('query')->with($current->isUsableAt(new DateTimeImmutable('2026-03-10')) && !$saveFails ? 'COMMIT' : 'ROLLBACK')->once()->andReturn(0);
    $bookings = Mockery::mock(BookingRepository::class);
    $attendees = Mockery::mock(AttendeeRepository::class);
    if ($current->isUsableAt(new DateTimeImmutable('2026-03-10'))) {
        $save = $bookings->expects('save')->once();
        if ($saveFails) {
            $save->andThrow(new RuntimeException('save failed'));
        } else {
            $save->andReturn(new BookingId(123));
            $attendees->expects('saveAll')->once();
        }
        if ($counterExists) {
            $db->expects('update')->once()->with('wp_postmeta', ['meta_value' => '2'], ['meta_id' => 42])->andReturn(1);
        } else {
            $db->expects('insert')->once()->with('wp_postmeta', ['post_id' => 44, 'meta_key' => '_used', 'meta_value' => '1'])->andReturn(1);
        }
    } else {
        $bookings->shouldNotReceive('save');
        $db->shouldNotReceive('update');
    }
    $coupons = Mockery::mock(CouponRepository::class);
    $coupons->expects('find')->once()->andReturn($current);
    $events = Mockery::mock(EventRepository::class);
    $events->expects('find')->once()->andReturn($event);
    $clock = Mockery::mock(Clock::class);
    $clock->allows('now')->andReturn(new DateTimeImmutable('2026-03-10'));
    return [new WpBookingWriter($db, $bookings, $attendees, $coupons, $events, new CouponEligibility(), $clock), $booking];
}

test('booking and coupon usage are committed together', function () {
    [$writer, $booking] = writerFixture(writerCoupon(1));
    expect($writer->save($booking)->toInt())->toBe(123);
});

test('a concurrently exhausted coupon is rejected under the lock', function () {
    [$writer, $booking] = writerFixture(writerCoupon(2));
    expect(fn () => $writer->save($booking))->toThrow(DomainException::class, 'Coupon is not valid or has expired.');
});

test('a failed booking rolls back the coupon redemption', function () {
    [$writer, $booking] = writerFixture(writerCoupon(1), true);
    expect(fn () => $writer->save($booking))->toThrow(RuntimeException::class, 'save failed');
});

test('the first redemption creates a usage counter', function () {
    [$writer, $booking] = writerFixture(writerCoupon(0), false, false);
    expect($writer->save($booking)->toInt())->toBe(123);
});

test('coupon redemption fails closed when storage is not transactional', function () {
    $db = Mockery::mock(Database::class);
    $db->allows('getPrefix')->andReturn('wp_');
    $db->allows('prepare')->andReturn('show status');
    $db->allows('getResults')->andReturn([
        ['Name' => 'wp_posts', 'Engine' => 'MyISAM'],
        ['Name' => 'wp_postmeta', 'Engine' => 'InnoDB'],
        ['Name' => 'wp_ctx_event_bookings', 'Engine' => 'InnoDB'],
        ['Name' => 'wp_ctx_event_attendees', 'Engine' => 'InnoDB'],
    ]);
    $db->shouldNotReceive('query');
    $bookings = Mockery::mock(BookingRepository::class);
    $bookings->shouldNotReceive('save');
    $attendees = Mockery::mock(AttendeeRepository::class);
    $coupons = Mockery::mock(CouponRepository::class);
    $events = Mockery::mock(EventRepository::class);
    $clock = Mockery::mock(Clock::class);
    $writer = new WpBookingWriter($db, $bookings, $attendees, $coupons, $events, new CouponEligibility(), $clock);

    expect(fn () => $writer->save(writerBooking(FakeEventFactory::create(44), writerCoupon(0))))
        ->toThrow(RuntimeException::class, 'Coupon bookings require transactional database tables.');
});
