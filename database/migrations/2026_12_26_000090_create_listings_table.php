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
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('uniq_listings_public_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('type', ['car'])->default('car');
            $table->enum('status', self::STATUSES)->default('draft');

            $table->unsignedInteger('brand_id')->nullable();
            $table->unsignedInteger('model_id')->nullable();
            $table->unsignedInteger('governorate_id')->nullable();
            $table->unsignedInteger('area_id')->nullable();
            $table->unsignedInteger('color_id')->nullable();
            $table->unsignedInteger('body_type_id')->nullable();
            $table->unsignedInteger('fuel_type_id')->nullable();
            $table->unsignedInteger('transmission_id')->nullable();
            $table->unsignedInteger('condition_id')->nullable();

            $table->unsignedSmallInteger('year')->nullable();
            $table->decimal('price', 12, 2)->unsigned()->nullable();
            $table->unsignedInteger('mileage')->nullable();

            $table->string('title', 150)->nullable();
            $table->text('description')->nullable();
            $table->text('search_text')->nullable();

            $table->text('plate_number')->nullable();
            $table->text('vin')->nullable();

            $table->string('rejection_reason_code', 50)->nullable();
            $table->string('moderation_note', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('first_published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->timestamp('auto_suspended_at')->nullable();

            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('favourites_count')->default(0);
            $table->unsignedSmallInteger('reports_count')->default(0);
            $table->unsignedInteger('content_version')->default(1);

            $table->timestamps();
            $table->softDeletes();

            $table->foreign('brand_id', 'fk_listings_brand')->references('id')->on('brands')->restrictOnDelete();
            $table->foreign('governorate_id', 'fk_listings_governorate')->references('id')->on('governorates')->restrictOnDelete();
            $table->foreign('color_id', 'fk_listings_color')->references('id')->on('colors')->restrictOnDelete();
            $table->foreign('body_type_id', 'fk_listings_body_type')->references('id')->on('body_types')->restrictOnDelete();
            $table->foreign('fuel_type_id', 'fk_listings_fuel_type')->references('id')->on('fuel_types')->restrictOnDelete();
            $table->foreign('transmission_id', 'fk_listings_transmission')->references('id')->on('transmissions')->restrictOnDelete();
            $table->foreign('condition_id', 'fk_listings_condition')->references('id')->on('listing_conditions')->restrictOnDelete();

            $table->foreign(['area_id', 'governorate_id'], 'fk_listings_area_governorate')
                ->references(['id', 'governorate_id'])->on('areas')
                ->restrictOnDelete()->restrictOnUpdate();

            $table->foreign(['model_id', 'brand_id'], 'fk_listings_model_brand')
                ->references(['id', 'brand_id'])->on('car_models')
                ->restrictOnDelete()->restrictOnUpdate();

            $table->index(['status', 'published_at', 'id'], 'idx_listings_feed');
            $table->index(['status', 'governorate_id', 'published_at'], 'idx_listings_gov_feed');
            $table->index(['status', 'brand_id', 'model_id', 'year'], 'idx_listings_brand_model');
            $table->index(['status', 'price'], 'idx_listings_price');
            $table->index(['status', 'governorate_id', 'price'], 'idx_listings_gov_price');
            $table->index(['status', 'governorate_id', 'brand_id', 'published_at'], 'idx_listings_gov_brand_feed');
            $table->index(['user_id', 'status', 'updated_at'], 'idx_listings_user_status');
            $table->index(['status', 'expires_at'], 'idx_listings_expiry');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE listings ADD FULLTEXT INDEX ft_listings_search (search_text) WITH PARSER ngram');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
