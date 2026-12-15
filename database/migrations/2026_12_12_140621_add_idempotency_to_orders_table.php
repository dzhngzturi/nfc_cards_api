<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('idempotency_key')
                ->nullable();

            $table->string('request_hash', 64)
                ->nullable();

            $table->unique(
                'idempotency_key',
                'orders_idempotency_key_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(
                'orders_idempotency_key_unique'
            );

            $table->dropColumn([
                'idempotency_key',
                'request_hash',
            ]);
        });
    }
};
