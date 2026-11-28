<?php

declare(strict_types=1);

namespace App\Helpers;

use InvalidArgumentException;

/** The one place percentage math happens (rules/money.md). Pure and static. */
final class Money
{
    private const int BASIS_POINTS_PER_WHOLE = 10_000;

    private const int HALF = 5_000;

    /**
     * Half-up percentage of a non-negative amount. 12990 @ 1000 bp → 1299.
     * intdiv truncates toward zero, so adding half the divisor first rounds .5 up.
     */
    public static function percentOf(int $agorot, int $basisPoints): int
    {
        if ($agorot < 0 || $basisPoints < 0) {
            throw new InvalidArgumentException("Money::percentOf takes non-negative values, got {$agorot} @ {$basisPoints} bp.");
        }

        return intdiv($agorot * $basisPoints + self::HALF, self::BASIS_POINTS_PER_WHOLE);
    }
}
