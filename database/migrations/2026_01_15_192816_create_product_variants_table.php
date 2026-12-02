<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            $table->string('slug'); // graphite, gold, custom
            $table->string('name'); // Graphite, Gold, Custom Design

            // цена на варианта (custom ще е по-скъп)
            $table->unsignedInteger('price_cents');

            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);

            // custom design variant
            $table->boolean('is_custom_design')->default(false);

            // { "front": "...", "back": "..." } за готовите
            $table->json('images')->nullable();

            // доп. инфо: материал, финиш и т.н.
            $table->json('meta')->nullable();

            $table->timestamps();

            $table->unique(['product_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
