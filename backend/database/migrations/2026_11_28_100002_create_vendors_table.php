<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 200); // the notification target: logged, never mailed
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendors');
    }
};
