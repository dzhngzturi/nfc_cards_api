<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('image_url', 2048)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Do not truncate existing data when rolling back.
        $lengthFunction = DB::connection()->getDriverName() === 'sqlite'
            ? 'length'
            : 'char_length';

        if (DB::table('categories')
            ->whereRaw("{$lengthFunction}(image_url) > ?", [255])
            ->exists()) {
            throw new \RuntimeException(
                'Cannot reduce categories.image_url: some values exceed 255 characters.'
            );
        }

        Schema::table('categories', function (Blueprint $table) {
            $table->string('image_url', 255)->nullable()->change();
        });
    }
};
