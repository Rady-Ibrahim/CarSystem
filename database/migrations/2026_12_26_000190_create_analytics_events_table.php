<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_name', 64);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('anonymous_id', 64)->nullable();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $table->json('properties')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['event_name', 'occurred_at'], 'idx_analytics_event_time');
            $table->index(['listing_id', 'event_name', 'occurred_at'], 'idx_analytics_listing_event_time');
            $table->index(['user_id', 'occurred_at'], 'idx_analytics_user_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
    }
};
