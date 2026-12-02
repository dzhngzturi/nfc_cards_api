<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // guest checkout
            $table->unsignedBigInteger('user_id')->nullable()->change();

            // guest tracking token
            if (!Schema::hasColumn('orders', 'guest_token')) {
                $table->uuid('guest_token')->nullable()->unique()->after('user_id');
            }

            // optional but recommended
            if (!Schema::hasColumn('orders', 'currency')) {
                $table->string('currency', 3)->default('EUR')->after('total_cents');
            }
            if (!Schema::hasColumn('orders', 'subtotal_cents')) {
                $table->unsignedInteger('subtotal_cents')->default(0)->after('total_cents');
            }
            if (!Schema::hasColumn('orders', 'shipping_cents')) {
                $table->unsignedInteger('shipping_cents')->default(0)->after('subtotal_cents');
            }
            if (!Schema::hasColumn('orders', 'discount_cents')) {
                $table->unsignedInteger('discount_cents')->default(0)->after('shipping_cents');
            }

            if (!Schema::hasColumn('orders', 'payment_status')) {
                $table->string('payment_status')->default('unpaid')->after('status'); // unpaid|paid|failed|refunded
            }
            if (!Schema::hasColumn('orders', 'payment_provider')) {
                $table->string('payment_provider')->nullable()->after('payment_status'); // stripe|revolut|cod...
            }
            if (!Schema::hasColumn('orders', 'payment_ref')) {
                $table->string('payment_ref')->nullable()->after('payment_provider');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // down intentionally minimal
        });
    }
};
