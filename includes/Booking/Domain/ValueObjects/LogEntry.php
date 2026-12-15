<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Domain\ValueObjects;

use Contexis\Events\Booking\Domain\Enums\BookingLogEvent;
use Contexis\Events\Booking\Domain\Enums\BookingLogLevel;
use Contexis\Events\Shared\Domain\ValueObjects\Actor;

/**
 * @phpstan-type LogEntryData array{
 *     eventType?: string,
 *     level?: string,
 *     actor?: array<string, mixed>,
 *     timestamp?: string,
 *     message?: string|null,
 *     cancellationReason?: string
 * }
 */

final readonly class LogEntry
{
    public function __construct(
        public BookingLogEvent $eventType,
        public BookingLogLevel $level,
        public Actor $actor,
		public \DateTimeImmutable $timestamp,
        public ?string $message = null,
        public ?string $cancellationReason = null,
    ) {
    }

	 /** @phpstan-param LogEntryData $data */
    public static function fromArray(array $data): self
    {
        return new self(
            eventType: BookingLogEvent::from((string) ($data['eventType'] ?? $data['eventType'] ?? BookingLogEvent::Updated->value)),
            level: BookingLogLevel::from((string) ($data['level'] ?? BookingLogLevel::Info->value)),
            actor: Actor::fromArray((array) ($data['actor'] ?? [])),
            timestamp: new \DateTimeImmutable((string) ($data['timestamp'] ?? 'now')),
            message: isset($data['message']) ? (string) $data['message'] : null,
            cancellationReason: $data['cancellationReason'] ?? null,
        );
    }

	/**
	 * @return LogEntryData
	 */
    public function toArray(): array
    {
        return [
            'eventType' => $this->eventType->value,
            'level' => $this->level->value,
            'actor' => $this->actor->toArray(),
            'timestamp' => $this->timestamp->format(DATE_ATOM),
            'message' => $this->message,
            ...($this->cancellationReason === null ? [] : ['cancellationReason' => $this->cancellationReason]),
        ];
    }
}
