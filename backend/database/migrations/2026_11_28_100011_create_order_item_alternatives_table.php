<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** The other vendors' prices for an item at order time: the order's price comparison. */
    public function up(): void
    {
        Schema::create('order_item_alternatives', function (Blueprint $table): void {
            $table->id(); // nothing references it, so identity keeps the bulk insert simple
            $table->foreignUlid('order_item_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->index()->constrained()->noActionOnDelete();
            $table->string('vendor_name', 150); // snapshot
            $table->bigInteger('unit_price_agorot');
            $table->bigInteger('extra_cost_agorot'); // (unit price − the winner's) × quantity
            $table->tinyInteger('sequence'); // 1 = next-cheapest
            $table->timestamp('created_at', 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_alternatives');
    }
};
