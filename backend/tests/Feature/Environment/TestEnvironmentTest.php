<?php

declare(strict_types=1);

namespace Tests\Feature\Environment;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class TestEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_run_on_sql_server_in_the_test_database(): void
    {
        $this->assertSame('sqlsrv', DB::connection()->getDriverName());
        $this->assertSame('marketplace_test', DB::scalar('SELECT DB_NAME()'));
    }

    public function test_the_test_database_uses_read_committed_snapshot(): void
    {
        $this->assertSame(1, (int) DB::scalar(
            'SELECT is_read_committed_snapshot_on FROM sys.databases WHERE name = DB_NAME()',
        ));
    }

    public function test_migrations_ran_inside_the_refreshed_database(): void
    {
        $this->assertTrue(Schema::hasTable('failed_jobs'));
    }

    public function test_redis_is_reachable_and_queued_jobs_wait_for_commit(): void
    {
        $this->assertTrue((bool) Redis::connection()->ping());
        $this->assertTrue(config('queue.connections.redis.after_commit'));
    }
}
