<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governorates', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name_ar', 100);
            $table->string('name_en', 100)->nullable();
            $table->string('slug', 100)->unique('uniq_governorates_slug');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'idx_governorates_active_sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('governorates');
    }
};
