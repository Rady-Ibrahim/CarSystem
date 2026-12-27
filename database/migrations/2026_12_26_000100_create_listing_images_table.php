<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_images', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('uniq_listing_images_public_id');
            $table->foreignId('listing_id')->constrained('listings')->restrictOnDelete();
            $table->string('disk', 30)->default('s3');
            $table->string('original_path', 500)->nullable();
            $table->json('variants')->nullable();
            $table->string('mime', 30)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->unsignedBigInteger('primary_key')->nullable()->storedAs('IF(is_primary = 1, listing_id, NULL)');
            $table->enum('processing_status', ['pending', 'processing', 'ready', 'failed'])->default('pending');
            $table->string('failure_code', 40)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('primary_key', 'uniq_listing_images_primary_key');
            $table->index(['listing_id', 'sort_order'], 'idx_listing_images_listing_sort');
            $table->index(['listing_id', 'processing_status'], 'idx_listing_images_listing_status');
            $table->index(['processing_status', 'created_at'], 'idx_listing_images_status_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_images');
    }
};
