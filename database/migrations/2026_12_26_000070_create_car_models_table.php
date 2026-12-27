<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('car_models', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('brand_id');
            $table->string('name_ar', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('name_key', 120);
            $table->string('slug', 160)->unique('uniq_car_models_slug');
            $table->json('aliases')->nullable();
            $table->unsignedSmallInteger('year_start')->nullable();
            $table->unsignedSmallInteger('year_end')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('brand_id', 'fk_car_models_brand')
                ->references('id')->on('brands')
                ->restrictOnDelete()->restrictOnUpdate();

            $table->unique(['brand_id', 'name_key'], 'uniq_car_models_brand_name_key');
            $table->unique(['id', 'brand_id'], 'uniq_car_models_id_brand');
            $table->index(['brand_id', 'is_active', 'sort_order'], 'idx_car_models_brand_active_sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('car_models');
    }
};
