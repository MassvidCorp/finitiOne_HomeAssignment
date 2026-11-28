<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('sub_order_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained()->noActionOnDelete();
            // The exact offer that won, as it was at order time.
            $table->foreignId('vendor_product_id')->index()->constrained()->noActionOnDelete();
            $table->string('product_name', 200); // snapshot
            $table->integer('quantity');
            $table->bigInteger('unit_price_agorot');
            $table->bigInteger('subtotal_agorot');
            $table->bigInteger('discount_agorot');
            $table->bigInteger('total_agorot');
            $table->bigInteger('savings_agorot'); // vs the next-cheapest vendor, pre-discount
            $table->timestamps(3);
        });

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT ck_oi_quantity CHECK (quantity >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
