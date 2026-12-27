<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATUSES = ['draft', 'pending', 'published', 'rejected', 'suspended', 'sold', 'expired', 'deleted'];

    public function up(): void
    {
        Schema::create('listing_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->enum('from_status', self::STATUSES)->nullable();
            $table->enum('to_status', self::STATUSES);
            $table->enum('actor_type', ['user', 'admin', 'system']);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('reason_code', 50)->nullable();
            $table->string('note', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['listing_id', 'created_at'], 'idx_status_history_listing_created');
            $table->index(['to_status', 'created_at'], 'idx_status_history_to_created');
            $table->index(['actor_type', 'actor_id'], 'idx_status_history_actor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_status_history');
    }
};
