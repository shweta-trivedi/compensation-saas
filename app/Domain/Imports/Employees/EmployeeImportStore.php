<?php

namespace App\Domain\Imports\Employees;

use App\Domain\Imports\Files\SpreadsheetFile;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRow;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Moves import rows between the uploaded file and the import_rows table, in bulk.
 */
final class EmployeeImportStore
{
    private const CHUNK = 500;

    public function file(ImportBatch $batch): SpreadsheetFile
    {
        return new SpreadsheetFile(Storage::disk('local')->path($batch->file_path), $batch->source);
    }

    /**
     * Replace the batch's rows with the rows in its file.
     */
    public function loadRows(ImportBatch $batch): int
    {
        ImportRow::query()->where('import_batch_id', $batch->id)->delete();

        $now = now();
        $count = 0;

        $this->file($batch)->rows()
            ->map(fn (array $raw, int $rowNumber) => [
                'tenant_id' => $batch->tenant_id,
                'import_batch_id' => $batch->id,
                'row_number' => $rowNumber,
                'raw' => json_encode($raw, JSON_THROW_ON_ERROR),
                'normalized' => '{}',
                'errors' => '[]',
                'warnings' => '[]',
                'changes' => '{}',
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->chunk(self::CHUNK)
            ->each(function ($chunk) use (&$count): void {
                ImportRow::query()->insert($chunk->values()->all());
                $count += $chunk->count();
            });

        return $count;
    }

    /**
     * Save the planner's results for many rows with a few statements instead of one per row.
     *
     * @param  Collection<int, ImportRow>  $rows
     */
    public function saveRows(Collection $rows): void
    {
        $now = now();

        $rows->chunk(self::CHUNK)->each(function (Collection $chunk) use ($now): void {
            ImportRow::query()->upsert(
                $chunk->map(fn (ImportRow $row) => [
                    'id' => $row->id,
                    'tenant_id' => $row->tenant_id,
                    'import_batch_id' => $row->import_batch_id,
                    'row_number' => $row->row_number,
                    'raw' => json_encode($row->raw, JSON_THROW_ON_ERROR),
                    'normalized' => json_encode((object) $row->normalized, JSON_THROW_ON_ERROR),
                    'errors' => json_encode($row->errors, JSON_THROW_ON_ERROR),
                    'warnings' => json_encode($row->warnings, JSON_THROW_ON_ERROR),
                    'changes' => json_encode((object) $row->changes, JSON_THROW_ON_ERROR),
                    'action' => $row->action?->value,
                    'employee_id' => $row->employee_id,
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $now,
                ])->values()->all(),
                ['id'],
                ['normalized', 'errors', 'warnings', 'changes', 'action', 'employee_id', 'updated_at'],
            );
        });
    }
}
