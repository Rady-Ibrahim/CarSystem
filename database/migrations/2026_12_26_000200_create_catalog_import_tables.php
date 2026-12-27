<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->enum('type', ['governorates', 'areas', 'brands', 'models']);
            $table->string('original_filename', 255);
            $table->string('disk', 30);
            $table->string('path', 500);
            $table->enum('status', ['pending', 'processing', 'completed', 'completed_with_errors', 'failed'])->default('pending');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('created_rows')->default(0);
            $table->unsignedInteger('updated_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->string('error_file_path', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'created_at'], 'idx_catalog_imports_type_created');
            $table->index('status', 'idx_catalog_imports_status');
        });

        Schema::create('catalog_import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('catalog_imports')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('column_name', 100)->nullable();
            $table->string('error_code', 50)->nullable();
            $table->string('message', 500);
            $table->json('raw_data')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['import_id', 'row_number'], 'idx_catalog_import_errors_import_row');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_import_errors');
        Schema::dropIfExists('catalog_imports');
    }
};
