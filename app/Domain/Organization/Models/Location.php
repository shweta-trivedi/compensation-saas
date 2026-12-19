<?php

namespace App\Domain\Organization\Models;

use App\Domain\Employees\Models\Employee;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An office or work location.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $country_code
 * @property string|null $currency
 * @property string|null $timezone
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'country_code', 'currency', 'timezone'])]
class Location extends Model
{
    use BelongsToTenant;

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
