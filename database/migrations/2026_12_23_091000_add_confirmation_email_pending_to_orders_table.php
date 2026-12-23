<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Existing orders have unknown delivery history; do not resend them.
            $table->boolean('confirmation_email_pending')->default(false);
            $table->index(
                ['confirmation_email_pending', 'id'],
                'orders_confirmation_pending_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_confirmation_pending_index');
            $table->dropColumn('confirmation_email_pending');
        });
    }
};
