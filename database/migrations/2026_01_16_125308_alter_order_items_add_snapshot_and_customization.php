<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            if (!Schema::hasColumn('order_items', 'product_name')) {
                $table->string('product_name')->nullable()->after('product_id');
            }
            if (!Schema::hasColumn('order_items', 'variant_name')) {
                $table->string('variant_name')->nullable()->after('product_variant_id');
            }
            if (!Schema::hasColumn('order_items', 'image_front')) {
                $table->string('image_front')->nullable()->after('variant_name');
            }

            // personalization like Ninja Cards (name/company/qr_url/font sizes/logo)
            if (!Schema::hasColumn('order_items', 'customization')) {
                $table->json('customization')->nullable()->after('line_total_cents');
            }
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            // down intentionally minimal
        });
    }
};
