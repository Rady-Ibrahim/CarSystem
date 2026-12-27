<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name_ar', 100);
            $table->string('name_en', 100)->nullable();
            $table->string('name_key', 120);
            $table->string('slug', 120)->unique('uniq_brands_slug');
            $table->json('aliases')->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique('name_key', 'uniq_brands_name_key');
            $table->index(['is_active', 'is_popular', 'sort_order'], 'idx_brands_active_popular_sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brands');
    }
};
