<?php

declare(strict_types=1);

namespace Contexis\Events\Shared\Infrastructure\Spreadsheet;

use Shuchkin\SimpleXLSXGen;

/** Prevents spreadsheet markup and formulas from being interpreted as cell data. */
final class SafeSpreadsheetRows
{
    /**
     * @param array<int, array<int, scalar|null>> $rows
     * @return array<int, array<int, scalar|null>>
     */
    public static function forXlsx(array $rows): array
    {
        return array_map(
            static fn (array $row): array => array_map(self::cell(...), $row),
            $rows,
        );
    }

    private static function cell(mixed $value): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        // Only plain non-negative numbers and ISO dates are passed to the
        // library's type detection. Everything else is explicitly text.
        if (preg_match('/\A(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,8})?\z/D', $value) === 1
            || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?\z/D', $value) === 1) {
            return $value;
        }

        return SimpleXLSXGen::raw($value);
    }
}
