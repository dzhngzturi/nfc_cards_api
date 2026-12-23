<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('image_front', 2048)->nullable()->change();
        });
    }

    public function down(): void
    {
        $lengthFunction = DB::connection()->getDriverName() === 'sqlite'
            ? 'length'
            : 'char_length';

        if (DB::table('order_items')
            ->whereRaw("{$lengthFunction}(image_front) > ?", [255])
            ->exists()
        ) {
            throw new \RuntimeException(
                'Cannot reduce order_items.image_front: some values exceed 255 characters.'
            );
        }

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('image_front', 255)->nullable()->change();
        });
    }
};
