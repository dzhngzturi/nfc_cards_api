<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_events', function (Blueprint $table) {
            $table->foreignId('profile_id')
                ->nullable()
                ->after('card_id')
                ->constrained('profiles')
                ->nullOnDelete();

            $table->index(
                ['profile_id', 'card_id', 'created_at'],
                'card_events_profile_card_date_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('card_events', function (Blueprint $table) {
            $table->dropForeign(['profile_id']);

            $table->dropIndex(
                'card_events_profile_card_date_idx'
            );

            $table->dropColumn('profile_id');
        });
    }
};
