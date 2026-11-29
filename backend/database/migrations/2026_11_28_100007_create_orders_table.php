<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('customer_id')->constrained()->noActionOnDelete();
            // NOT NULL: a SQL Server unique index admits only one NULL.
            $table->string('idempotency_key', 64)->unique();
            $table->char('request_fingerprint', 64);
            $table->string('status', 20);
            $table->char('currency', 3);
            $table->bigInteger('subtotal_agorot');
            $table->bigInteger('discount_agorot');
            $table->bigInteger('total_agorot');
            // vs the next-cheapest vendor of each item, at order time (decision 28)
            $table->bigInteger('savings_agorot');
            $table->timestamps(3);
        });

        // "My orders, newest first" (ULID = time) and the lifetime totals, both without reading the
        // table. Also the index for the customer_id foreign key.
        DB::statement('CREATE INDEX ix_orders_customer ON orders (customer_id, id) INCLUDE (created_at, subtotal_agorot, discount_agorot, total_agorot, savings_agorot)');
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
