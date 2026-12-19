<?php

namespace App\Domain\Employees\Models;

use App\Domain\Employees\EmployeeSource;
use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\EmploymentType;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\JobFamily;
use App\Domain\Organization\Models\JobLevel;
use App\Domain\Organization\Models\Location;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An employee of a customer company (not a login user).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $employee_code ID from the customer's HR system; unique per company
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
 * @property string|null $job_title
 * @property int|null $department_id
 * @property int|null $location_id
 * @property int|null $job_family_id
 * @property int|null $job_level_id
 * @property int|null $manager_id
 * @property EmploymentType $employment_type
 * @property EmployeeStatus $status
 * @property CarbonImmutable $hire_date
 * @property CarbonImmutable|null $termination_date
 * @property array<string, mixed> $custom_fields
 * @property EmployeeSource $source
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read string $full_name
 * @property-read Department|null $department
 * @property-read Location|null $location
 * @property-read JobFamily|null $jobFamily
 * @property-read JobLevel|null $jobLevel
 * @property-read Employee|null $manager
 * @property-read EmployeeCompensation|null $currentCompensation
 */
#[Fillable([
    'employee_code', 'first_name', 'last_name', 'email', 'job_title',
    'department_id', 'location_id', 'job_family_id', 'job_level_id', 'manager_id',
    'employment_type', 'status', 'hire_date', 'termination_date', 'custom_fields', 'source',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = [
        'custom_fields' => '{}',
        'employment_type' => 'full_time',
        'status' => 'active',
        'source' => 'manual',
    ];

    protected static function newFactory(): EmployeeFactory
    {
        return EmployeeFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'employment_type' => EmploymentType::class,
            'status' => EmployeeStatus::class,
            'source' => EmployeeSource::class,
            'hire_date' => 'date',
            'termination_date' => 'date',
            'custom_fields' => 'array',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<JobFamily, $this>
     */
    public function jobFamily(): BelongsTo
    {
        return $this->belongsTo(JobFamily::class);
    }

    /**
     * @return BelongsTo<JobLevel, $this>
     */
    public function jobLevel(): BelongsTo
    {
        return $this->belongsTo(JobLevel::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function directReports(): HasMany
    {
        return $this->hasMany(Employee::class, 'manager_id');
    }

    /**
     * Salary history, newest first.
     *
     * @return HasMany<EmployeeCompensation, $this>
     */
    public function compensations(): HasMany
    {
        return $this->hasMany(EmployeeCompensation::class)->orderByDesc('effective_from');
    }

    /**
     * The open-ended (current) salary record.
     *
     * @return HasOne<EmployeeCompensation, $this>
     */
    public function currentCompensation(): HasOne
    {
        return $this->hasOne(EmployeeCompensation::class)->whereNull('effective_to');
    }
}
