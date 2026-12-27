<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('governorate_id');
            $table->string('name_ar', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('name_key', 120);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('governorate_id', 'fk_areas_governorate')
                ->references('id')->on('governorates')
                ->restrictOnDelete()->restrictOnUpdate();

            $table->unique(['governorate_id', 'name_key'], 'uniq_areas_governorate_name_key');
            $table->unique(['id', 'governorate_id'], 'uniq_areas_id_governorate');
            $table->index(['governorate_id', 'is_active', 'sort_order'], 'idx_areas_governorate_active_sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('areas');
    }
};
