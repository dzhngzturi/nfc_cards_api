<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_notifications', function (Blueprint $table) {
            $table->timestamp('read_at')
                ->nullable();

            $table->foreignId('read_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->index(
                ['channel', 'read_at'],
                'subscription_notifications_unread_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('subscription_notifications', function (Blueprint $table) {
            $table->dropIndex(
                'subscription_notifications_unread_index'
            );

            $table->dropConstrainedForeignId('read_by');

            $table->dropColumn('read_at');
        });
    }
};
