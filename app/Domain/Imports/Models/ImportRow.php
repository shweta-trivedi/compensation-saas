<?php

namespace App\Domain\Imports\Models;

use App\Domain\Imports\RowAction;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One data row of an import file, with what we understood, what is wrong and what will change.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $import_batch_id
 * @property int $row_number line number in the file (header = 1)
 * @property array<string, string|null> $raw original values keyed by file header
 * @property array<string, mixed> $normalized cleaned values keyed by field
 * @property list<array{field: string|null, message: string}> $errors
 * @property list<array{field: string|null, message: string}> $warnings
 * @property RowAction|null $action
 * @property array<string, array{0: mixed, 1: mixed}> $changes field => [old, new]
 * @property int|null $employee_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ImportBatch $batch
 */
#[Fillable(['import_batch_id', 'row_number', 'raw', 'normalized', 'errors', 'warnings', 'action', 'changes', 'employee_id'])]
class ImportRow extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'raw' => 'array',
            'normalized' => 'array',
            'errors' => 'array',
            'warnings' => 'array',
            'changes' => 'array',
            'action' => RowAction::class,
        ];
    }

    /**
     * @return BelongsTo<ImportBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
