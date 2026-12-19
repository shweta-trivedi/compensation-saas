<?php

namespace Tests\Feature\Imports;

use App\Domain\Employees\Gender;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Employees\Models\EmployeePayComponent;
use App\Domain\Employees\Models\EmployeeRating;
use App\Domain\Imports\Employees\EmployeeFields;
use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Jobs\CommitEmployeeImport;
use App\Domain\Imports\Jobs\ValidateEmployeeImport;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRow;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 1.5 fields: grade, organization, country, gender, approvers,
 * variable pay %, allowances, custom fields and ratings.
 */
class EmployeeProfileImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'Emp ID,Employee Name,Gender,Grade,Business Unit,Division,Cost Center,Country,City,Role Start Date,Reports To,Approver 1,Hire Date,Annual Salary,Currency,Variable Pay %,Transport Allowance,Performance Rating,Highest Qualification';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->tenant = Tenant::factory()->create(['default_currency' => 'INR']);
    }

    private function as(\Closure $callback): mixed
    {
        return app(TenantContext::class)->runAs($this->tenant, $callback);
    }

    /**
     * @param  list<string>  $lines
     * @param  array<string, mixed>  $options
     */
    private function import(array $lines, array $options = []): ImportBatch
    {
        $path = 'imports/'.uniqid().'.csv';
        Storage::disk('local')->put($path, implode("\n", [self::HEADER, ...$lines])."\n");
        $headers = str_getcsv(self::HEADER);

        $batch = $this->as(fn () => ImportBatch::create([
            'type' => ImportBatch::TYPE_EMPLOYEES,
            'source' => 'csv',
            'status' => ImportStatus::Uploaded,
            'original_filename' => 'employees.csv',
            'file_path' => $path,
            'headers' => $headers,
            'mapping' => EmployeeFields::autoMap($headers),
            'options' => [
                'date_order' => 'dmy', 'auto_create' => true, 'salary_effective_date' => '2026-01-01', 'rating_period' => '2025',
                'extras' => ['Transport Allowance' => 'allowance', 'Highest Qualification' => 'custom'],
                ...$options,
            ],
        ]));

        (new ValidateEmployeeImport($batch->id, $this->tenant->id))->handle(app(TenantContext::class));
        $this->as(fn () => $batch->refresh()->update(['status' => ImportStatus::Committing]));
        (new CommitEmployeeImport($batch->id, $this->tenant->id))->handle(app(TenantContext::class));

        return $this->as(fn () => $batch->refresh());
    }

    private const BOSS = 'E1,Meera Iyer,F,G9,Acme India,APAC,CC-100,India,Bengaluru,01/01/2020,,,15/01/2016,5000000,INR,30,,Outstanding,MBA';

    private const RAVI = 'E2,Ravi Kumar,Male,G5,Acme India,APAC,CC-110,IN,Pune,01/04/2024,E1,E1,01/04/2022,1800000,INR,10,"24,000",Exceeds,B.Tech';

    public function test_auto_mapping_recognises_the_new_columns()
    {
        $mapping = EmployeeFields::autoMap(str_getcsv(self::HEADER));

        $this->assertSame('Grade', $mapping['grade']);
        $this->assertNull($mapping['job_level']);
        $this->assertSame('Business Unit', $mapping['business_unit']);
        $this->assertSame('Approver 1', $mapping['approver_1_code']);
        $this->assertSame('Variable Pay %', $mapping['variable_target_percent']);
        $this->assertSame('Performance Rating', $mapping['performance_rating']);
        $this->assertSame(['Transport Allowance' => 'allowance'], EmployeeFields::suggestExtras(str_getcsv(self::HEADER), $mapping));
    }

    public function test_the_full_profile_is_saved()
    {
        $batch = $this->import([self::BOSS, self::RAVI]);
        $this->assertSame(2, $batch->created_count, json_encode($this->as(fn () => ImportRow::pluck('errors')->all())) ?: '');

        $this->as(function () {
            $ravi = Employee::where('employee_code', 'E2')
                ->with(['grade', 'businessUnit', 'division', 'costCenter', 'approver1', 'currentCompensation', 'currentPayComponents'])
                ->firstOrFail();

            $this->assertSame(Gender::Male, $ravi->gender);
            $this->assertSame('G5', $ravi->grade?->code);
            $this->assertSame('Acme India', $ravi->businessUnit?->name);
            $this->assertSame('APAC', $ravi->division?->name);
            $this->assertSame('CC-110', $ravi->costCenter?->name);
            $this->assertSame('IN', $ravi->country_code);
            $this->assertSame('Pune', $ravi->city);
            $this->assertSame('2024-04-01', $ravi->role_start_date?->toDateString());
            $this->assertSame('E1', $ravi->approver1?->employee_code);
            $this->assertSame('10.00', $ravi->currentCompensation?->variable_target_percent);
            $this->assertSame('24000.00', $ravi->currentPayComponents->first()?->amount);
            $this->assertSame('Transport Allowance', $ravi->currentPayComponents->first()?->name);
            $this->assertSame('B.Tech', $ravi->custom_fields['Highest Qualification']);
            $this->assertSame('Exceeds', EmployeeRating::where('employee_id', $ravi->id)->where('period', '2025')->value('rating'));
            $this->assertSame(2, Grade::count());
        });
    }

    public function test_reimporting_the_same_profile_changes_nothing()
    {
        $this->import([self::BOSS, self::RAVI]);
        $second = $this->import([self::BOSS, self::RAVI]);

        $this->assertSame(2, $second->unchanged_count, json_encode($this->as(fn () => ImportRow::where('import_batch_id', $second->id)->pluck('changes')->all())) ?: '');
    }

    public function test_variable_pay_and_allowance_changes_keep_history()
    {
        $this->import([self::BOSS, self::RAVI]);
        $changed = str_replace(['1800000,INR,10,"24,000"'], ['1800000,INR,12,"30,000"'], self::RAVI);
        $batch = $this->import([self::BOSS, $changed], ['salary_effective_date' => '2026-04-01']);

        $this->assertSame(1, $batch->updated_count);
        $row = $this->as(fn () => ImportRow::where('import_batch_id', $batch->id)->where('action', 'update')->firstOrFail());
        $this->assertSame(['10.00', '12.00'], $row->changes['variable_target_percent']);
        $this->assertSame(['24000.00 INR', '30000.00 INR'], $row->changes['allowance:Transport Allowance']);

        $this->as(function () {
            $ravi = Employee::where('employee_code', 'E2')->firstOrFail();
            $this->assertSame(2, EmployeeCompensation::where('employee_id', $ravi->id)->count());
            $allowances = EmployeePayComponent::where('employee_id', $ravi->id)->orderBy('effective_from')->get();
            $this->assertCount(2, $allowances);
            $this->assertSame('2026-03-31', $allowances[0]->effective_to?->toDateString());
        });
    }

    public function test_bad_new_values_are_reported()
    {
        $batch = $this->import([
            self::BOSS,
            'E3,Bad Gender,Robot,G5,,,,,,,,,01/04/2022,1000000,INR,,,,',          // 3 unknown gender
            'E4,Bad Country,F,G5,,,,Narnia,,,,,01/04/2022,1000000,INR,,,,',       // 4 unknown country
            'E5,Self Approver,F,G5,,,,,,,,E5,01/04/2022,1000000,INR,,,,',          // 5 approves self
            'E6,Ghost Approver,F,G5,,,,,,,,E99,01/04/2022,1000000,INR,,,,',        // 6 approver not found
            'E7,Bad Variable,F,G5,,,,,,,,,01/04/2022,1000000,INR,900,,,',          // 7 variable > 500
            'E8,No Base,F,G5,,,,,,,,,01/04/2022,,,10,,,',                          // 8 variable without base
            'E9,Bad Allowance,F,G5,,,,,,,,,01/04/2022,1000000,INR,,lots,,',        // 9 allowance not a number
        ]);

        $errors = $this->as(fn () => ImportRow::where('import_batch_id', $batch->id)->orderBy('row_number')->get()
            ->filter(fn (ImportRow $r) => $r->errors !== [])->pluck('row_number')->all());

        $this->assertSame([3, 4, 5, 6, 7, 8, 9], array_values($errors));
        $this->assertSame(1, $batch->created_count);
    }

    public function test_gender_is_visible_only_with_the_sensitive_permission()
    {
        $this->import([self::BOSS, self::RAVI]);
        $ravi = $this->as(fn () => Employee::where('employee_code', 'E2')->firstOrFail());

        $hr = User::factory()->withRole(Roles::HR_ADMIN)->create(['tenant_id' => $this->tenant->id]);
        $manager = User::factory()->withRole(Roles::DEPT_MANAGER)->create(['tenant_id' => $this->tenant->id]);

        $this->actingAs($hr)->get(route('employees.show', $ravi))
            ->assertInertia(fn (Assert $page) => $page->where('employee.gender', 'Male'));
        $this->actingAs($manager)->get(route('employees.show', $ravi))
            ->assertInertia(fn (Assert $page) => $page->where('employee.gender', null));
    }
}
