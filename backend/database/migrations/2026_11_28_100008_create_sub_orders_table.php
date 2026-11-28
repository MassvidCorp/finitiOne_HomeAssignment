<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The slice of an order one vendor fulfils.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('sub_orders', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->index()->constrained()->noActionOnDelete();
            $table->string('vendor_name', 150); // snapshot: reads never join vendors
            $table->string('status', 20);
            $table->bigInteger('subtotal_agorot');
            $table->bigInteger('discount_agorot');
            $table->bigInteger('total_agorot');
            $table->dateTime('notified_at', 3)->nullable();
            $table->timestamps(3);

            // One sub-order per vendor per order. Also the index for order_id.
            $table->unique(['order_id', 'vendor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_orders');
    }
};
