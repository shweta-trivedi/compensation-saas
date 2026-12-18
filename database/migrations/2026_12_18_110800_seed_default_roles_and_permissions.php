<?php

use App\Domain\Tenancy\Authorization\Roles;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Create the default roles and permissions (also runs in tests via RefreshDatabase).
     * To apply later changes to the matrix, run: php artisan permissions:sync
     */
    public function up(): void
    {
        Roles::sync();
    }

    public function down(): void
    {
        // Roles are removed together with the permission tables.
    }
};
