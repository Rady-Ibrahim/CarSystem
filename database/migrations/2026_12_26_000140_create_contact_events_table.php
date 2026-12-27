<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('ip_hash', 64)->nullable();
            $table->char('user_agent_hash', 64)->nullable();
            $table->enum('channel', ['phone', 'whatsapp'])->default('phone');
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at'], 'idx_contact_events_user_created');
            $table->index(['listing_id', 'created_at'], 'idx_contact_events_listing_created');
            $table->index('created_at', 'idx_contact_events_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_events');
    }
};
