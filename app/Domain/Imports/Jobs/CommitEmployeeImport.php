<?php

namespace App\Domain\Imports\Jobs;

use App\Domain\Imports\Employees\EmployeeImportCommitter;
use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Tenancy\Models\Tenant;

/**
 * Saves a validated import. All or nothing: if anything fails, no employee changes.
 */
class CommitEmployeeImport extends ImportJob
{
    protected function process(ImportBatch $batch, Tenant $tenant): void
    {
        if ($batch->status !== ImportStatus::Committing) {
            return;
        }

        app(EmployeeImportCommitter::class)->commit($batch, $tenant);
    }
}
