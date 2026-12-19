<?php

namespace Tests\Feature\Imports;

use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Imports\Employees\EmployeeFields;
use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Jobs\CommitEmployeeImport;
use App\Domain\Imports\Jobs\ValidateEmployeeImport;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRow;
use App\Domain\Imports\RowAction;
use App\Domain\Organization\Models\Department;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmployeeImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'Employee ID,Full Name,Email,Department,Location,Manager ID,Hire Date,Annual Salary,Currency';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->tenant = Tenant::factory()->create(['default_currency' => 'USD']);
    }

    private function as(\Closure $callback): mixed
    {
        return app(TenantContext::class)->runAs($this->tenant, $callback);
    }

    /**
     * @param  list<string>  $lines
     * @param  array<string, mixed>  $options
     */
    private function import(array $lines, array $options = [], bool $commit = true): ImportBatch
    {
        $path = 'imports/'.uniqid().'.csv';
        Storage::disk('local')->put($path, implode("\n", [self::HEADER, ...$lines])."\n");

        $batch = $this->as(fn () => ImportBatch::create([
            'type' => ImportBatch::TYPE_EMPLOYEES,
            'source' => 'csv',
            'status' => ImportStatus::Uploaded,
            'original_filename' => 'employees.csv',
            'file_path' => $path,
            'headers' => str_getcsv(self::HEADER),
            'mapping' => EmployeeFields::autoMap(str_getcsv(self::HEADER)),
            'options' => ['date_order' => 'dmy', 'auto_create' => true, 'salary_effective_date' => '2026-01-01', ...$options],
        ]));

        (new ValidateEmployeeImport($batch->id, $this->tenant->id))->handle(app(TenantContext::class));

        if ($commit) {
            $this->as(fn () => $batch->refresh()->update(['status' => ImportStatus::Committing]));
            (new CommitEmployeeImport($batch->id, $this->tenant->id))->handle(app(TenantContext::class));
        }

        return $this->as(fn () => $batch->refresh());
    }

    /**
     * @return array<int, list<string>> row number => error messages
     */
    private function errors(ImportBatch $batch): array
    {
        return $this->as(fn () => ImportRow::where('import_batch_id', $batch->id)->orderBy('row_number')->get()
            ->filter(fn (ImportRow $r) => $r->errors !== [])
            ->mapWithKeys(fn (ImportRow $r) => [$r->row_number => array_column($r->errors, 'message')])
            ->all());
    }

    public function test_auto_mapping_recognises_common_headers()
    {
        $mapping = EmployeeFields::autoMap(str_getcsv(self::HEADER));

        $this->assertSame('Employee ID', $mapping['employee_code']);
        $this->assertSame('Full Name', $mapping['full_name']);
        $this->assertSame('Annual Salary', $mapping['base_salary']);
        $this->assertSame('Manager ID', $mapping['manager_code']);
    }

    public function test_a_clean_file_creates_employees_reference_data_managers_and_salaries()
    {
        $batch = $this->import([
            'E2,Ravi Kumar,ravi@acme.test,Engineering,Pune,E1,01/04/2022,"₹18,00,000",INR',
            'E1,Anita Desai,anita@acme.test,Leadership,Pune,,15/01/2020,"$150,000",',
        ]);

        $this->assertSame(ImportStatus::Completed, $batch->status);
        $this->assertSame(2, $batch->created_count);

        $this->as(function () {
            $ravi = Employee::where('employee_code', 'E2')->with('manager', 'currentCompensation')->firstOrFail();
            $this->assertSame('Ravi', $ravi->first_name);
            $this->assertSame('Kumar', $ravi->last_name);
            $this->assertSame('E1', $ravi->manager?->employee_code);
            $this->assertSame('2022-04-01', $ravi->hire_date->toDateString());
            $this->assertSame('1800000.00', $ravi->currentCompensation?->base_salary);
            $this->assertSame('INR', $ravi->currentCompensation?->currency);
            $this->assertSame(2, Department::count());

            // Blank currency falls back to the company currency.
            $this->assertSame('USD', Employee::where('employee_code', 'E1')->firstOrFail()->currentCompensation?->currency);
        });
    }

    public function test_importing_the_same_file_twice_changes_nothing()
    {
        $lines = ['E1,Anita Desai,anita@acme.test,Leadership,Pune,,15/01/2020,150000,USD'];
        $this->import($lines);
        $second = $this->import($lines);

        $this->assertSame(0, $second->created_count);
        $this->assertSame(0, $second->updated_count);
        $this->assertSame(1, $second->unchanged_count);
        $this->assertSame(1, $this->as(fn () => EmployeeCompensation::count()));
    }

    public function test_a_salary_change_keeps_history_instead_of_overwriting()
    {
        $this->import(['E1,Anita Desai,anita@acme.test,Leadership,Pune,,15/01/2020,150000,USD']);
        $batch = $this->import(['E1,Anita Desai,anita@acme.test,Leadership,Pune,,15/01/2020,165000,USD'], ['salary_effective_date' => '2026-04-01']);

        $this->assertSame(1, $batch->updated_count);

        $this->as(function () {
            $history = EmployeeCompensation::orderBy('effective_from')->get();
            $this->assertCount(2, $history);
            $this->assertSame('2026-03-31', $history[0]->effective_to?->toDateString());
            $this->assertNull($history[1]->effective_to);
            $this->assertSame('165000.00', $history[1]->base_salary);
        });
    }

    public function test_blank_cells_do_not_erase_existing_values()
    {
        $this->import(['E1,Anita Desai,anita@acme.test,Leadership,Pune,,15/01/2020,150000,USD']);
        $this->import(['E1,Anita Desai,,,,,15/01/2020,,']);

        $this->as(function () {
            $anita = Employee::with('department')->firstOrFail();
            $this->assertSame('anita@acme.test', $anita->email);
            $this->assertSame('Leadership', $anita->department?->name);
        });
    }

    public function test_bad_rows_are_reported_and_skipped_while_good_rows_import()
    {
        $batch = $this->import([
            'E1,Anita Desai,anita@acme.test,Leadership,Pune,,15/01/2020,150000,USD',  // 2 ok
            ',No Code,nocode@acme.test,Sales,Pune,,15/01/2020,50000,USD',             // 3 missing id
            'E1,Dup Code,dup@acme.test,Sales,Pune,,15/01/2020,50000,USD',             // 4 duplicate id
            'E4,Bad Email,not-an-email,Sales,Pune,,15/01/2020,50000,USD',             // 5 bad email
            'E5,Bad Date,e5@acme.test,Sales,Pune,,31/02/2021,50000,USD',              // 6 impossible date
            'E6,Bad Salary,e6@acme.test,Sales,Pune,,15/01/2021,negotiable,USD',       // 7 salary text
            'E7,No Boss,e7@acme.test,Sales,Pune,E999,15/01/2021,50000,USD',           // 8 unknown manager
            'E8,Self Boss,e8@acme.test,Sales,Pune,E8,15/01/2021,50000,USD',           // 9 own manager
            'E9,Loop A,e9@acme.test,Sales,Pune,E10,15/01/2021,50000,USD',             // 10 loop
            'E10,Loop B,e10@acme.test,Sales,Pune,E9,15/01/2021,50000,USD',            // 11 loop
            'E11,Same Mail,anita@acme.test,Sales,Pune,,15/01/2021,50000,USD',         // 12 duplicate email
        ]);

        $errors = $this->errors($batch);
        $this->assertSame([3, 4, 5, 6, 7, 8, 9, 10, 11, 12], array_keys($errors));
        $this->assertStringContainsString('row 2', $errors[4][0]);
        $this->assertSame(1, $batch->created_count);
        $this->assertSame(10, $batch->error_rows);
        $this->assertSame(1, $this->as(fn () => Employee::count()));
    }

    public function test_unknown_reference_data_is_an_error_when_auto_create_is_off()
    {
        $batch = $this->import(['E1,Anita Desai,anita@acme.test,Leadership,Pune,,15/01/2020,150000,USD'], ['auto_create' => false]);

        $this->assertSame(1, $batch->error_rows);
        $this->assertSame(0, $this->as(fn () => Department::count()));
    }

    public function test_the_preview_lists_new_reference_data_and_writes_nothing()
    {
        $batch = $this->import(['E1,Anita Desai,anita@acme.test,Leadership,Pune,,15/01/2020,150000,USD'], commit: false);

        $this->assertSame(ImportStatus::Validated, $batch->status);
        $this->assertSame(['Leadership'], $batch->summary['new_reference']['department']);
        $this->assertSame(0, $this->as(fn () => Employee::count()));
        $this->assertSame(RowAction::Create, $this->as(fn () => ImportRow::firstOrFail()->action));
    }

    public function test_an_import_only_sees_its_own_companys_employees()
    {
        $other = Tenant::factory()->create();
        app(TenantContext::class)->runAs($other, fn () => Employee::factory()->create(['employee_code' => 'E1', 'email' => 'anita@acme.test']));

        $batch = $this->import(['E1,Anita Desai,anita@acme.test,Leadership,Pune,,15/01/2020,150000,USD']);

        $this->assertSame(1, $batch->created_count);
        $this->assertSame(1, app(TenantContext::class)->runAs($other, fn () => Employee::count()));
    }
}
