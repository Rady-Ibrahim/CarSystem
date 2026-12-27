<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('email', 190)->unique('uniq_admins_email');
            $table->string('password');
            $table->enum('role', ['moderator', 'super_admin'])->default('moderator');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();

            $table->index(['role', 'is_active'], 'idx_admins_role_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admins');
    }
};
