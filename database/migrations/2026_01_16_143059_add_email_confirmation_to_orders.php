<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
  public function up(): void
  {
    Schema::table('orders', function (Blueprint $table) {
      if (!Schema::hasColumn('orders', 'email_confirm_token')) {
        $table->string('email_confirm_token', 64)->nullable()->unique()->after('guest_token');
      }
      if (!Schema::hasColumn('orders', 'email_confirmed_at')) {
        $table->timestamp('email_confirmed_at')->nullable()->after('email_confirm_token');
      }
    });
  }

  public function down(): void
  {
    Schema::table('orders', function (Blueprint $table) {
      // optional
    });
  }
};
