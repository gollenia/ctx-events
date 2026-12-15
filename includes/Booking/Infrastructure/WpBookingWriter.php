<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Infrastructure;

use Contexis\Events\Booking\Application\Contracts\BookingWriter;
use Contexis\Events\Booking\Domain\AttendeeRepository;
use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Domain\BookingRepository;
use Contexis\Events\Booking\Domain\ValueObjects\BookingId;
use Contexis\Events\Event\Domain\EventRepository;
use Contexis\Events\Payment\Domain\CouponEligibility;
use Contexis\Events\Payment\Domain\CouponRepository;
use Contexis\Events\Payment\Infrastructure\CouponMeta;
use Contexis\Events\Payment\Infrastructure\CouponPost;
use Contexis\Events\Shared\Domain\Contracts\Clock;
use Contexis\Events\Shared\Infrastructure\Contracts\Database;
use Contexis\Events\Shared\Infrastructure\Enums\DatabaseOutput;

/** Serializes voucher redemptions and commits the counter with the booking. */
final readonly class WpBookingWriter implements BookingWriter
{
    public function __construct(
        private Database $database,
        private BookingRepository $bookings,
        private AttendeeRepository $attendees,
        private CouponRepository $coupons,
        private EventRepository $events,
        private CouponEligibility $eligibility,
        private Clock $clock,
    ) {}

    public function save(Booking $booking): BookingId
    {
        if ($booking->coupon === null) {
            return $this->saveBooking($booking);
        }

        $this->ensureTransactionalStorage();
        $couponId = $booking->coupon->id->toInt();
        if ($this->database->query('START TRANSACTION') === false) {
            throw new \RuntimeException('Could not start coupon redemption transaction.');
        }

        try {
            $this->lockCoupon($couponId);
            clean_post_cache($couponId);
            clean_post_cache($booking->eventId->toInt());
            $coupon = $this->coupons->find($booking->coupon->id);
            $event = $this->events->find($booking->eventId);
            if ($coupon === null || $event === null || !$coupon->hasSameRedemptionTerms($booking->coupon)) {
                throw new \DomainException('The coupon is no longer available.');
            }
            $this->eligibility->assertApplicable($coupon, $event, $this->clock->now());
            $this->incrementUsage($couponId);
            $bookingId = $this->saveBooking($booking);
            if ($this->database->query('COMMIT') === false) {
                throw new \RuntimeException('Could not commit coupon redemption.');
            }
        } catch (\Throwable $exception) {
            $this->database->query('ROLLBACK');
            throw $exception;
        } finally {
            clean_post_cache($couponId);
        }

        return $bookingId;
    }

    private function ensureTransactionalStorage(): void
    {
        $prefix = $this->database->getPrefix();
        $tables = [$prefix . 'posts', $prefix . 'postmeta', $prefix . BookingMigration::TABLE_NAME, $prefix . AttendeeMigration::TABLE_NAME];
        $query = $this->database->prepare('SHOW TABLE STATUS WHERE Name IN (%s, %s, %s, %s)', ...$tables);
        $results = $this->database->getResults($query, DatabaseOutput::ARRAY_ASSOC);
        $engines = [];
        foreach ($results as $row) {
            if (is_array($row) && is_string($row['Name'] ?? null) && is_string($row['Engine'] ?? null)) {
                $engines[$row['Name']] = strtolower($row['Engine']);
            }
        }
        foreach ($tables as $table) {
            if (($engines[$table] ?? '') !== 'innodb') {
                throw new \RuntimeException('Coupon bookings require transactional database tables.');
            }
        }
    }

    private function saveBooking(Booking $booking): BookingId
    {
        $bookingId = $this->bookings->save($booking);
        $this->attendees->saveAll($booking->attendees, $bookingId);
        return $bookingId;
    }

    private function lockCoupon(int $couponId): void
    {
        $posts = $this->database->getPrefix() . 'posts';
        $query = $this->database->prepare(
            "SELECT ID FROM {$posts} WHERE ID = %d AND post_type = %s AND post_status = 'publish' FOR UPDATE",
            $couponId,
            CouponPost::POST_TYPE,
        );
        if ($this->database->getVar($query) === null) {
            throw new \DomainException('The coupon is no longer available.');
        }
    }

    private function incrementUsage(int $couponId): void
    {
        $table = $this->database->getPrefix() . 'postmeta';
        $query = $this->database->prepare(
            "SELECT meta_id, meta_value FROM {$table} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC LIMIT 1 FOR UPDATE",
            $couponId,
            CouponMeta::USED,
        );
        $row = $this->database->getRow($query, DatabaseOutput::ARRAY_ASSOC);
        if ($row === null) {
            $result = $this->database->insert($table, ['post_id' => $couponId, 'meta_key' => CouponMeta::USED, 'meta_value' => '1']);
        } elseif (is_array($row) && isset($row['meta_id'])) {
            $result = $this->database->update($table, ['meta_value' => (string) (max(0, (int) ($row['meta_value'] ?? 0)) + 1)], ['meta_id' => (int) $row['meta_id']]);
        } else {
            throw new \RuntimeException('Invalid coupon usage record.');
        }
        if ($result === false) {
            throw new \RuntimeException('Failed to record coupon usage.');
        }
    }
}
