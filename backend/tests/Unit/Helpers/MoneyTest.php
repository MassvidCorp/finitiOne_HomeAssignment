<?php

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use App\Helpers\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    /** @return array<string, array{int, int, int}> */
    public static function percentages(): array
    {
        return [
            '10% of 129.90' => [12_990, 1_000, 1_299],
            'exactly .5 rounds up' => [14_950, 500, 748],    // 747.5
            'just below .5 rounds down' => [14_202, 500, 710], // 710.1
            '.5 at one agora rounds up' => [1, 5_000, 1],    // 0.5
            'zero amount' => [0, 1_000, 0],
            'zero percent' => [12_990, 0, 0],
            '100% is the whole amount' => [12_990, 10_000, 12_990],
        ];
    }

    #[DataProvider('percentages')]
    public function test_percent_of_rounds_half_up(int $agorot, int $basisPoints, int $expected): void
    {
        $this->assertSame($expected, Money::percentOf($agorot, $basisPoints));
    }

    public function test_negative_input_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::percentOf(-100, 500);
    }
}
