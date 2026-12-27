<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATUSES = ['draft', 'pending', 'published', 'rejected', 'suspended', 'sold', 'expired', 'deleted'];

    public function up(): void
    {
        Schema::create('spare_part_listings', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('uniq_spare_part_listings_public_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('category_id')->nullable();
            $table->unsignedInteger('brand_id')->nullable();
            $table->unsignedInteger('model_id')->nullable();
            $table->unsignedInteger('governorate_id')->nullable();
            $table->unsignedInteger('area_id')->nullable();
            $table->enum('condition', ['new', 'used', 'refurbished'])->nullable();
            $table->json('fitment')->nullable();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->unsigned()->nullable();
            $table->text('search_text')->nullable();
            $table->enum('status', self::STATUSES)->default('draft');
            $table->string('rejection_reason_code', 50)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('content_version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('category_id', 'fk_spare_part_listings_category')->references('id')->on('spare_part_categories')->restrictOnDelete();
            $table->foreign('brand_id', 'fk_spare_part_listings_brand')->references('id')->on('brands')->restrictOnDelete();
            $table->foreign('governorate_id', 'fk_spare_part_listings_governorate')->references('id')->on('governorates')->restrictOnDelete();

            $table->foreign(['area_id', 'governorate_id'], 'fk_spare_part_listings_area_governorate')
                ->references(['id', 'governorate_id'])->on('areas')
                ->restrictOnDelete()->restrictOnUpdate();

            $table->foreign(['model_id', 'brand_id'], 'fk_spare_part_listings_model_brand')
                ->references(['id', 'brand_id'])->on('car_models')
                ->restrictOnDelete()->restrictOnUpdate();

            $table->index(['status', 'published_at'], 'idx_spare_part_listings_feed');
            $table->index(['user_id', 'status'], 'idx_spare_part_listings_user_status');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE spare_part_listings ADD FULLTEXT INDEX ft_spare_part_listings_search (search_text) WITH PARSER ngram');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('spare_part_listings');
    }
};
