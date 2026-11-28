<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->index()->constrained()->noActionOnDelete();
            $table->string('sku', 40)->unique();
            $table->string('name', 200);
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
