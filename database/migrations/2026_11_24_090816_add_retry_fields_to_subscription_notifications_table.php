<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_notifications', function (Blueprint $table) {
            $table->unsignedTinyInteger('attempts')
                ->default(0);

            $table->timestamp('last_attempt_at')
                ->nullable();

            $table->timestamp('next_attempt_at')
                ->nullable();

            $table->index(
                ['status', 'next_attempt_at'],
                'subscription_notifications_retry_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('subscription_notifications', function (Blueprint $table) {
            $table->dropIndex(
                'subscription_notifications_retry_index'
            );

            $table->dropColumn([
                'attempts',
                'last_attempt_at',
                'next_attempt_at',
            ]);
        });
    }
};
