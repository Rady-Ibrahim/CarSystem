<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spare_part_categories', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('parent_id')->nullable();
            $table->string('name_ar', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('name_key', 120);
            $table->string('slug', 140)->unique('uniq_spare_part_categories_slug');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('parent_id', 'fk_spare_part_categories_parent')
                ->references('id')->on('spare_part_categories')
                ->nullOnDelete()->restrictOnUpdate();

            $table->index(['parent_id', 'is_active', 'sort_order'], 'idx_spare_part_categories_parent_active_sort');
            $table->index('name_key', 'idx_spare_part_categories_name_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spare_part_categories');
    }
};
