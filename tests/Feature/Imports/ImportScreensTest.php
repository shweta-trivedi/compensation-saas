<?php

namespace Tests\Feature\Imports;

use App\Domain\Employees\Models\Employee;
use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ImportScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function hrAdmin(): User
    {
        return User::factory()->withRole(Roles::HR_ADMIN)->create();
    }

    private function sampleUpload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('employees-sample.csv', (string) file_get_contents(resource_path('samples/employees-sample.csv')));
    }

    private function batchFor(User $user): ImportBatch
    {
        /** @var Tenant $tenant */
        $tenant = $user->tenant;

        return app(TenantContext::class)->runAs($tenant, fn () => ImportBatch::query()->latest('id')->firstOrFail());
    }

    public function test_the_sample_file_goes_through_the_whole_wizard()
    {
        $user = $this->hrAdmin();

        // Upload → columns are matched automatically.
        $this->actingAs($user)->post(route('imports.store'), ['file' => $this->sampleUpload()])->assertRedirect();
        $batch = $this->batchFor($user);
        $this->assertSame(ImportStatus::Uploaded, $batch->status);
        $this->assertSame('Emp ID', $batch->mapping['employee_code']);
        $this->assertSame('Reports To', $batch->mapping['manager_code']);
        $this->assertSame('Annual Salary', $batch->mapping['base_salary']);

        $this->actingAs($user)->get(route('imports.show', $batch))
            ->assertInertia(fn (Assert $page) => $page->component('imports/Show')->has('sampleRows', 5));

        // Confirm the mapping → validation runs (the sync queue in tests runs it immediately).
        $this->actingAs($user)->put(route('imports.mapping', $batch), [
            'mapping' => $batch->mapping,
            'options' => ['date_order' => 'dmy', 'auto_create' => true, 'salary_effective_date' => '2026-12-01'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $batch = $this->batchFor($user);
        $this->assertSame(ImportStatus::Validated, $batch->status);
        $this->assertSame(50, $batch->total_rows);
        $this->assertSame(9, $batch->error_rows);
        $this->assertSame(41, $batch->created_count);

        $this->actingAs($user)->get(route('imports.show', [$batch, 'filter' => 'errors']))
            ->assertInertia(fn (Assert $page) => $page->has('rows.data', 9)->where('warningCount', 1));

        // Import → employees exist.
        $this->actingAs($user)->post(route('imports.commit', $batch))->assertRedirect();
        $this->assertSame(ImportStatus::Completed, $this->batchFor($user)->status);
        $this->assertSame(41, app(TenantContext::class)->runAs($user->tenant, fn () => Employee::count()));

        // Error report downloads; employees list and detail render.
        $this->actingAs($user)->get(route('imports.errors', $batch))->assertOk();
        $this->actingAs($user)->get(route('employees.index'))
            ->assertInertia(fn (Assert $page) => $page->component('employees/Index')->where('total', 41));
        $employee = app(TenantContext::class)->runAs($user->tenant, fn () => Employee::where('employee_code', 'E1021')->firstOrFail());
        $this->actingAs($user)->get(route('employees.show', $employee))
            ->assertInertia(fn (Assert $page) => $page->component('employees/Show')->has('compensations', 1));
        $this->actingAs($user)->get(route('organization.index'))->assertOk();
    }

    public function test_mapping_without_required_fields_is_rejected()
    {
        $user = $this->hrAdmin();
        $this->actingAs($user)->post(route('imports.store'), ['file' => $this->sampleUpload()]);
        $batch = $this->batchFor($user);

        $this->actingAs($user)->put(route('imports.mapping', $batch), [
            'mapping' => [...$batch->mapping, 'employee_code' => null],
            'options' => ['date_order' => 'dmy', 'auto_create' => true, 'salary_effective_date' => '2026-12-01'],
        ])->assertSessionHasErrors('mapping');
    }

    public function test_non_spreadsheet_files_are_rejected()
    {
        $this->actingAs($this->hrAdmin())
            ->post(route('imports.store'), ['file' => UploadedFile::fake()->create('photo.png', 10, 'image/png')])
            ->assertSessionHasErrors('file');
    }

    public function test_a_user_without_import_permission_cannot_import()
    {
        $manager = User::factory()->withRole(Roles::DEPT_MANAGER)->create();

        $this->actingAs($manager)->get(route('imports.index'))->assertForbidden();
        $this->actingAs($manager)->post(route('imports.store'), ['file' => $this->sampleUpload()])->assertForbidden();
    }

    public function test_salaries_are_hidden_without_salary_permission()
    {
        $manager = User::factory()->withRole(Roles::DEPT_MANAGER)->create();

        $this->actingAs($manager)->get(route('employees.index'))
            ->assertInertia(fn (Assert $page) => $page->where('canSeeSalary', false));
    }

    public function test_another_companys_import_cannot_be_opened()
    {
        $user = $this->hrAdmin();
        $this->actingAs($user)->post(route('imports.store'), ['file' => $this->sampleUpload()]);
        $batch = $this->batchFor($user);

        $this->actingAs($this->hrAdmin())->get(route('imports.show', $batch))->assertNotFound();
    }
}
