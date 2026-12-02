<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    
    public function up(): void
    {
        Schema::create('card_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_id')->constrained()->cascadeOnDelete();

            $table->string('event', 64);

            // ✅ NEW
            $table->string('social_key', 32)->nullable(); // linkedin/instagram/facebook/tiktok/twitter

            $table->string('session_id', 64)->nullable();
            $table->string('page', 128)->nullable();

            $table->string('device', 32)->nullable();
            $table->string('os', 32)->nullable();
            $table->string('browser', 32)->nullable();

            $table->string('referrer', 255)->nullable();
            $table->ipAddress('ip')->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamps();

            $table->index(['card_id', 'event']);
            $table->index(['card_id', 'social_key']); // ✅ NEW
            $table->index(['created_at']);

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_events');
    }
};
