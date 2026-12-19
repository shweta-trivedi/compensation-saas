<?php

namespace App\Domain\Imports\Models;

use App\Domain\Imports\ImportStatus;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded import file and its progress through the pipeline.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $type
 * @property string $source csv | xlsx
 * @property ImportStatus $status
 * @property string $original_filename
 * @property string $file_path
 * @property list<string> $headers
 * @property array<string, string|null> $mapping field key => file header
 * @property array<string, mixed> $options
 * @property array<string, mixed> $summary
 * @property int $total_rows
 * @property int $error_rows
 * @property int $created_count
 * @property int $updated_count
 * @property int $unchanged_count
 * @property string|null $error_message
 * @property int|null $created_by
 * @property CarbonImmutable|null $committed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 */
#[Fillable([
    'type', 'source', 'status', 'original_filename', 'file_path', 'headers', 'mapping', 'options', 'summary',
    'total_rows', 'error_rows', 'created_count', 'updated_count', 'unchanged_count',
    'error_message', 'created_by', 'committed_at',
])]
class ImportBatch extends Model
{
    use BelongsToTenant;

    public const TYPE_EMPLOYEES = 'employees';

    /** @var array<string, mixed> */
    protected $attributes = [
        'headers' => '[]',
        'mapping' => '{}',
        'options' => '{}',
        'summary' => '{}',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'headers' => 'array',
            'mapping' => 'array',
            'options' => 'array',
            'summary' => 'array',
            'committed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class)->orderBy('row_number');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }
}
