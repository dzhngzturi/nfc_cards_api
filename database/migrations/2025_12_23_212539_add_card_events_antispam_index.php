<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('card_events', function (Blueprint $table) {
            // за бърза проверка "има ли view в последните 10 сек"
            $table->index(['card_id', 'session_id', 'event', 'created_at'], 'card_events_antispam_idx');
        });
    }

    public function down(): void
    {
        Schema::table('card_events', function (Blueprint $table) {
            $table->dropIndex('card_events_antispam_idx');
        });
    }
};
