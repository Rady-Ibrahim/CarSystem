<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = ['colors', 'body_types', 'fuel_types', 'transmissions', 'listing_conditions'];

        foreach ($tables as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->increments('id');
                $table->string('name_ar', 100);
                $table->string('name_en', 100)->nullable();
                $table->string('slug', 100)->unique("uniq_{$name}_slug");
                if ($name === 'colors') {
                    $table->char('hex_code', 7)->nullable();
                }
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['is_active', 'sort_order'], "idx_{$name}_active_sort");
            });
        }
    }

    public function down(): void
    {
        foreach (['listing_conditions', 'transmissions', 'fuel_types', 'body_types', 'colors'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
