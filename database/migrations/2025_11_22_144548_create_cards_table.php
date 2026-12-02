<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cards', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->constrained()->onDelete('cascade');
           $table->unsignedBigInteger('profile_id')->nullable(); // Връзка към профила на потребителя
            // UID на NFC/QR картата – трябва да е уникален
            $table->string('uid')->unique();
            $table->string('label')->nullable(); // напр. "Main black card"
            $table->enum('status', ['active', 'inactive'])->default('active');

            $table->timestamp('last_scanned_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cards');
    }
};
