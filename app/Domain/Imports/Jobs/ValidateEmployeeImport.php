<?php

namespace App\Domain\Imports\Jobs;

use App\Domain\Imports\Employees\EmployeeImportPlanner;
use App\Domain\Imports\Employees\EmployeeImportStore;
use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Tenancy\Models\Tenant;
use RuntimeException;

/**
 * Reads the file, checks every row and works out what the import would do (the preview).
 */
class ValidateEmployeeImport extends ImportJob
{
    protected function process(ImportBatch $batch, Tenant $tenant): void
    {
        $store = app(EmployeeImportStore::class);
        $batch->update(['status' => ImportStatus::Validating, 'error_message' => null]);

        try {
            $total = $store->loadRows($batch);
        } catch (RuntimeException $e) {
            $batch->update(['status' => ImportStatus::Failed, 'error_message' => $e->getMessage()]);

            return;
        }

        if ($total === 0) {
            $batch->update(['status' => ImportStatus::Failed, 'error_message' => 'The file has a header row but no employee rows.']);

            return;
        }

        $rows = $batch->rows()->get();
        $result = (new EmployeeImportPlanner)->plan($batch, $tenant, $rows);
        $store->saveRows($rows);

        $batch->update([
            'status' => ImportStatus::Validated,
            'summary' => $result,
            'total_rows' => $result['counts']['total'],
            'error_rows' => $result['counts']['skip'],
            'created_count' => $result['counts']['create'],
            'updated_count' => $result['counts']['update'],
            'unchanged_count' => $result['counts']['unchanged'],
        ]);
    }
}
