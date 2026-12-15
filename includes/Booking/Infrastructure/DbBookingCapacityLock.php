<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Infrastructure;

use Contexis\Events\Booking\Application\Contracts\BookingCapacityLock;
use Contexis\Events\Event\Domain\ValueObjects\EventId;
use Contexis\Events\Shared\Infrastructure\Contracts\Database;

final readonly class DbBookingCapacityLock implements BookingCapacityLock
{
    public function __construct(private Database $db)
    {
    }

    public function run(EventId $eventId, callable $operation): mixed
    {
        $key = hash('sha256', BookingMigration::getTableName() . ':' . $eventId->toInt());
        if ($this->db->getVar($this->db->prepare('SELECT GET_LOCK(%s, 5)', $key)) !== '1') {
            throw new \RuntimeException('The booking is busy. Please try again.');
        }

        try {
            return $operation();
        } finally {
            $this->db->getVar($this->db->prepare('SELECT RELEASE_LOCK(%s)', $key));
        }
    }
}
