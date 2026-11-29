<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** The words of each product's name and SKU (Helpers\SearchTerms), so search is an index seek. */
    public function up(): void
    {
        Schema::create('product_terms', function (Blueprint $table): void {
            $table->string('term', 40);
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            $table->primary(['term', 'product_id']); // rare words: find their products
            $table->index(['product_id', 'term']);   // common words: check products in page order
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_terms');
    }
};
