<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('favourites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'listing_id'], 'uniq_favourites_user_listing');
            $table->index('listing_id', 'idx_favourites_listing');
            $table->index(['user_id', 'created_at'], 'idx_favourites_user_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favourites');
    }
};
