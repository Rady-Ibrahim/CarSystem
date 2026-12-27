<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('reason_code', ['fraud', 'sold', 'wrong_info', 'duplicate', 'prohibited', 'other']);
            $table->string('description', 1000)->nullable();
            $table->enum('status', ['open', 'dismissed', 'actioned'])->default('open');
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['listing_id', 'reporter_user_id'], 'uniq_reports_listing_reporter');
            $table->index(['status', 'created_at'], 'idx_reports_status_created');
            $table->index(['listing_id', 'status'], 'idx_reports_listing_status');
            $table->index(['reporter_user_id', 'created_at'], 'idx_reports_reporter_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
