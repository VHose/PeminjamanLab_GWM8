<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('temporary_user', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('email', 70)->unique();
            $table->string('phone', 15)->nullable();
            $table->string('pic_or_instansi', 100);
            $table->string('password', 100);
            $table->string('ip_address', 45);
            $table->timestamp('last_sent_at');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['ip_address', 'created_at']);
            $table->index(['ip_address', 'last_sent_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('temporary_user');
    }
};
