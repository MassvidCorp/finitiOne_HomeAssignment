<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// An offer: one vendor's price for one product.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('vendor_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->noActionOnDelete();
            $table->foreignId('product_id')->constrained()->noActionOnDelete();
            $table->bigInteger('price_agorot');
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);

            // One offer per vendor per product. Also the index for vendor_id.
            $table->unique(['vendor_id', 'product_id']);
        });

        DB::statement('ALTER TABLE vendor_products ADD CONSTRAINT ck_vp_price_positive CHECK (price_agorot > 0)');
        // A product's active offers, already cheapest first: a covered seek with no sort, however many
        // vendors sell it. Also the index for product_id.
        // The flag is a key column, not a filter: a filtered index can't match a bound parameter.
        DB::statement('CREATE INDEX ix_vp_lookup ON vendor_products (product_id, is_active, price_agorot, vendor_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_products');
    }
};
