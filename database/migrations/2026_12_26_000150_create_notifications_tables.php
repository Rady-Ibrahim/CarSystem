<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'read_at'], 'idx_notifications_notifiable_read');
            $table->index(['notifiable_type', 'notifiable_id', 'created_at'], 'idx_notifications_notifiable_created');
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->char('notification_id', 36)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('channel', ['push', 'sms']);
            $table->enum('status', ['queued', 'sent', 'failed', 'skipped'])->default('queued');
            $table->string('provider', 30)->nullable();
            $table->string('provider_message_id', 191)->nullable();
            $table->string('error_code', 50)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'idx_notification_deliveries_user_created');
            $table->index(['channel', 'status', 'created_at'], 'idx_notification_deliveries_channel_status');
            $table->index('notification_id', 'idx_notification_deliveries_notification');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notifications');
    }
};
