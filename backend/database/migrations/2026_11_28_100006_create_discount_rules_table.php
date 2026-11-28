<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The parameters of the discount engine. The behaviour lives in app/Discounts; one row is one
// configured instance of a rule, matched to its class by rule_key.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('discount_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('rule_key', 50)->index();
            $table->string('label', 100);
            $table->integer('basis_points');
            $table->foreignId('category_id')->nullable()->index()->constrained()->noActionOnDelete();
            $table->integer('min_quantity')->nullable();
            $table->string('loyalty_tier', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);
        });

        DB::statement('ALTER TABLE discount_rules ADD CONSTRAINT ck_dr_basis_points CHECK (basis_points BETWEEN 1 AND 10000)');
        DB::statement('ALTER TABLE discount_rules ADD CONSTRAINT ck_dr_min_quantity CHECK (min_quantity >= 2)');
        DB::statement("ALTER TABLE discount_rules ADD CONSTRAINT ck_dr_tier CHECK (loyalty_tier IN ('none', 'silver', 'gold'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_rules');
    }
};
