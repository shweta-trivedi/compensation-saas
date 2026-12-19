<?php

namespace App\Domain\Employees\Models;

use App\Domain\Employees\EmployeeSource;
use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\EmploymentType;
use App\Domain\Employees\Gender;
use App\Domain\Organization\Models\BusinessUnit;
use App\Domain\Organization\Models\CostCenter;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Division;
use App\Domain\Organization\Models\Grade;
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
 * @property int|null $grade_id
 * @property int|null $business_unit_id
 * @property int|null $division_id
 * @property int|null $cost_center_id
 * @property string|null $sub_function
 * @property string|null $employee_group
 * @property string|null $employee_role
 * @property string|null $country_code
 * @property string|null $city
 * @property Gender|null $gender sensitive
 * @property CarbonImmutable|null $role_start_date
 * @property int|null $approver_1_id
 * @property int|null $approver_2_id
 * @property int|null $approver_3_id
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
 * @property-read Grade|null $grade
 * @property-read BusinessUnit|null $businessUnit
 * @property-read Division|null $division
 * @property-read CostCenter|null $costCenter
 * @property-read Employee|null $approver1
 * @property-read Employee|null $approver2
 * @property-read Employee|null $approver3
 * @property-read EmployeeCompensation|null $currentCompensation
 */
#[Fillable([
    'employee_code', 'first_name', 'last_name', 'email', 'job_title',
    'department_id', 'location_id', 'job_family_id', 'job_level_id', 'manager_id',
    'grade_id', 'business_unit_id', 'division_id', 'cost_center_id', 'sub_function', 'employee_group', 'employee_role',
    'country_code', 'city', 'gender', 'role_start_date', 'approver_1_id', 'approver_2_id', 'approver_3_id',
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
            'role_start_date' => 'date',
            'gender' => Gender::class,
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

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /**
     * @return BelongsTo<BusinessUnit, $this>
     */
    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    /**
     * @return BelongsTo<Division, $this>
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /**
     * @return BelongsTo<CostCenter, $this>
     */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function approver1(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approver_1_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function approver2(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approver_2_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function approver3(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approver_3_id');
    }

    /**
     * Current allowances and other pay elements (open-ended records).
     *
     * @return HasMany<EmployeePayComponent, $this>
     */
    public function currentPayComponents(): HasMany
    {
        return $this->hasMany(EmployeePayComponent::class)->whereNull('effective_to')->orderBy('name');
    }

    /**
     * @return HasMany<EmployeePayComponent, $this>
     */
    public function payComponents(): HasMany
    {
        return $this->hasMany(EmployeePayComponent::class)->orderBy('name')->orderByDesc('effective_from');
    }

    /**
     * Performance ratings, newest period first.
     *
     * @return HasMany<EmployeeRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(EmployeeRating::class)->orderByDesc('period');
    }
}
