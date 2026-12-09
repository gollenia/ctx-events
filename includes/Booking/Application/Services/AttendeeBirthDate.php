<?php

declare(strict_types=1);

namespace Contexis\Events\Booking\Application\Services;

use DateTimeImmutable;

final class AttendeeBirthDate
{
    /** @param array<string, mixed> $metadata */
    public static function fromMetadata(array $metadata): ?DateTimeImmutable
    {
        $value = array_key_exists('birthdate', $metadata)
            ? $metadata['birthdate']
            : ($metadata['birth_date'] ?? null);

        if (!is_string($value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
