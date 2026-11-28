<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 200)->unique();
            $table->string('loyalty_tier', 20)->default('none');
            $table->string('password', 255); // bcrypt hash
            $table->string('remember_token', 100)->nullable();
            $table->timestamps(3);
        });

        DB::statement("ALTER TABLE customers ADD CONSTRAINT ck_customers_tier CHECK (loyalty_tier IN ('none', 'silver', 'gold'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
