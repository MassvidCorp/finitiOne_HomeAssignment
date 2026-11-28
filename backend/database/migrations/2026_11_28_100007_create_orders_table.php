<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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

            // "My orders, newest first": a seek on customer_id, already in id (ULID = time) order.
            // Also the index for the customer_id foreign key.
            $table->index(['customer_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
