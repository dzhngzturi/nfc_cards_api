<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
   
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();

            $table->string('full_name', 120);
            $table->string('email', 190);
            $table->string('phone', 40);
            $table->string('business_type', 80)->nullable();
            $table->text('message');

            // optional tracking
            $table->string('source', 32)->default('website'); // website / landing / etc
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 120)->nullable();
            $table->string('referrer', 255)->nullable();

            // anti-spam/meta
            $table->ipAddress('ip')->nullable();
            $table->text('user_agent')->nullable();

            // admin workflow
            $table->string('status', 24)->default('new'); // new/contacted/closed

            $table->timestamps();

            $table->index(['email']);
            $table->index(['status']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
