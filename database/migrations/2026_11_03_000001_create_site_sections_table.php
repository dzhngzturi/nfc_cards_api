
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_sections', function (Blueprint $table) {
            $table->id();

            // Page and section identity
            $table->string('page_key', 100)->default('home');
            $table->string('key', 100);

            // Section information
            $table->string('title');
            $table->string('type', 60)->default('hero');

            // Dynamic content
            $table->json('content');
            $table->json('settings')->nullable();

            // Display settings
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);

            // Timestamps and trash
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->unique(
                ['page_key', 'key'],
                'site_sections_page_key_unique'
            );

            $table->index(
                ['page_key', 'position'],
                'site_sections_page_position_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_sections');
    }
};
