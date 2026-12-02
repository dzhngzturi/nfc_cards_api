<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');

            $table->string('full_name');
            $table->string('job_title')->nullable();
            $table->string('company')->nullable();
            $table->string('avatar_url')->nullable();
            $table->string('cover_image_url')->nullable();

            $table->text('bio')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();

            // JSON s social links: { "linkedin": "...", "instagram": "...", ... }
            $table->json('social_links')->nullable();

            // future: režimi (standard, exchange, connect, jumplink)
            $table->string('mode')->default('standard');
            $table->string('jumplink_url')->nullable();

            $table->string('slug')->unique(); // za URL: /p/ivan-petrov
            $table->boolean('is_public')->default(true);

            $table->timestamps();
        });
    }


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
