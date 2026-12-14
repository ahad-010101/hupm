<?php

namespace App\Domain\Affiliates;

use InvalidArgumentException;

/**
 * A commission rate as integer basis points.  [WP-60, D-37, I-10]
 *
 * The admin types a percentage ("50", "12.5"); the database holds 5000 or
 * 1250. Converted with string arithmetic so no float ever touches a figure
 * that becomes money.
 */
final class CommissionRate
{
    public const MAX_BPS = 10000;

    /** "12.5" → 1250. The input is validated before it gets here. */
    public static function fromPercent(string $percent): int
    {
        $percent = trim($percent);

        if (preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $percent, $m) !== 1) {
            throw new InvalidArgumentException('A commission rate is a percentage with up to two decimals.');
        }

        $bps = ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');

        if ($bps > self::MAX_BPS) {
            throw new InvalidArgumentException('A commission rate cannot be more than 100%.');
        }

        return $bps;
    }

    /** As fromPercent(), but null instead of an exception. For validation. */
    public static function fromPercentOrNull(string $percent): ?int
    {
        try {
            return self::fromPercent($percent);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** 1250 → "12.5", 5000 → "50". For display and for refilling a form. */
    public static function toPercent(int $bps): string
    {
        $whole = intdiv($bps, 100);
        $fraction = rtrim(str_pad((string) ($bps % 100), 2, '0', STR_PAD_LEFT), '0');

        return $fraction === '' ? (string) $whole : "{$whole}.{$fraction}";
    }
}
