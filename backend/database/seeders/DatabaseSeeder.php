<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class DatabaseSeeder extends Seeder
{
    /** Seeds an empty database only, all or nothing, so every `docker compose up` can run it. */
    public function run(): void
    {
        if (DB::table('vendors')->exists()) {
            return;
        }

        DB::transaction(fn() => $this->call(DemoSeeder::class));
    }
}
