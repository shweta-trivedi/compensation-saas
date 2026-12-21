<?php

namespace App\Domain\Compensation\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * 1 unit of `currency` = `rate` units of the company's default currency, from `effective_from`.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $currency
 * @property string $rate
 * @property CarbonImmutable $effective_from
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['currency', 'rate', 'effective_from', 'created_by'])]
class ExchangeRate extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:8',
            'effective_from' => 'date',
        ];
    }
}
