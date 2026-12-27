<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('uniq_users_public_id');
            $table->string('phone', 20)->nullable()->unique('uniq_users_phone');
            $table->char('phone_hash', 64)->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('name', 100)->nullable();
            $table->string('avatar_path', 255)->nullable();
            $table->enum('status', ['active', 'suspended', 'deleted'])->default('active');
            $table->boolean('push_enabled')->default(true);
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('phone_hash', 'idx_users_phone_hash');
            $table->index(['status', 'created_at'], 'idx_users_status_created');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
