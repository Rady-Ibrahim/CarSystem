<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20);
            $table->enum('purpose', ['login', 'delete_account'])->default('login');
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['phone', 'purpose', 'created_at'], 'idx_otp_phone_purpose_created');
            $table->index('expires_at', 'idx_otp_expires');
            $table->index(['phone', 'purpose', 'consumed_at'], 'idx_otp_phone_consumed');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_codes');
    }
};
