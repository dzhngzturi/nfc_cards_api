<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_address', 500)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Do not truncate existing data when rolling back.
        $lengthFunction = DB::connection()->getDriverName() === 'sqlite'
            ? 'length'
            : 'char_length';

        if (DB::table('orders')
            ->whereRaw("{$lengthFunction}(shipping_address) > ?", [255])
            ->exists()) {
            throw new \RuntimeException(
                'Cannot reduce orders.shipping_address: some values exceed 255 characters.'
            );
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_address', 255)->nullable()->change();
        });
    }
};
