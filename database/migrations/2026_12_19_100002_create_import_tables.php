<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('source', 20);
            $table->string('status', 20)->index();
            $table->string('original_filename');
            $table->string('file_path');
            $table->jsonb('headers')->default(new Expression("'[]'::jsonb"));
            $table->jsonb('mapping')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('options')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('summary')->default(new Expression("'{}'::jsonb"));
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('unchanged_count')->default(0);
            $table->text('error_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->jsonb('raw');
            $table->jsonb('normalized')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('errors')->default(new Expression("'[]'::jsonb"));
            $table->jsonb('warnings')->default(new Expression("'[]'::jsonb"));
            $table->string('action', 20)->nullable();
            $table->jsonb('changes')->default(new Expression("'{}'::jsonb"));
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamps();

            $table->unique(['import_batch_id', 'row_number']);
            $table->index(['import_batch_id', 'action']);
        });

        Schema::create('import_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('name', 100);
            $table->jsonb('mapping');
            $table->timestamps();

            $table->unique(['tenant_id', 'type', 'name']);
        });

        Schema::table('employee_compensations', function (Blueprint $table) {
            $table->foreign('import_batch_id')->references('id')->on('import_batches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employee_compensations', function (Blueprint $table) {
            $table->dropForeign(['import_batch_id']);
        });
        Schema::dropIfExists('import_mappings');
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('import_batches');
    }
};
