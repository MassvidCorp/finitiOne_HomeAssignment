<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;

trait AssertsQueryCount
{
    /**
     * @template T
     *
     * @param Closure(): T $fn
     * @return T
     */
    protected function assertQueryCount(int $expected, Closure $fn): mixed
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $fn();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame($expected, count($queries), "Expected {$expected} queries, ran " . count($queries) . ":\n"
            . implode("\n", array_map(static fn(array $q): string => '  ' . $q['query'], $queries)));

        return $result;
    }
}
