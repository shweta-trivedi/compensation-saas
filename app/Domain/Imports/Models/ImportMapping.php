<?php

namespace App\Domain\Imports\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A saved column mapping ("our BambooHR export") to reuse on the next import.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $type
 * @property string $name
 * @property array<string, string|null> $mapping
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['type', 'name', 'mapping'])]
class ImportMapping extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['mapping' => 'array'];
    }
}
