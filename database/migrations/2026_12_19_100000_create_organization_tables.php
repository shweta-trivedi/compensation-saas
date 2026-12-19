<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Organization reference data: locations, departments, job families, job levels.
 * Names are unique per company (case-insensitive) so imports can match them by name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->char('country_code', 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->foreignId('parent_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('job_families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->timestamps();
        });

        Schema::create('job_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->unsignedSmallInteger('rank')->default(0);
            $table->timestamps();
        });

        foreach (['locations' => 'name', 'departments' => 'name', 'job_families' => 'name', 'job_levels' => 'code'] as $table => $column) {
            DB::statement("CREATE UNIQUE INDEX {$table}_tenant_{$column}_unique ON {$table} (tenant_id, lower({$column}))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_levels');
        Schema::dropIfExists('job_families');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('locations');
    }
};
