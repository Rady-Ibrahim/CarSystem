<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique('uniq_settings_key');
            $table->json('value');
            $table->string('group', 50)->nullable();
            $table->string('description', 255)->nullable();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('group', 'idx_settings_group');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
