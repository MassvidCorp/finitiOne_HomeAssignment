<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The audit trail: one applied discount rule on one order line, snapshotted.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_item_discounts', function (Blueprint $table): void {
            $table->id(); // nothing references it, so identity keeps the bulk insert simple
            $table->foreignUlid('order_item_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('discount_rule_id')->index()->constrained()->noActionOnDelete();
            $table->string('rule_key', 50);
            $table->string('label', 100);
            $table->integer('basis_points');
            $table->bigInteger('amount_agorot');
            $table->tinyInteger('sequence'); // application order, 1-based
            $table->timestamp('created_at', 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_discounts');
    }
};
