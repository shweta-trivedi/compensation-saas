<?php

namespace Tests\Feature\Compensation;

use App\Domain\Compensation\Models\SalaryBand;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SalaryBandScreensTest extends TestCase
{
    use RefreshDatabase;

    private function compManager(): User
    {
        return User::factory()->withRole(Roles::COMP_MANAGER)->create();
    }

    private function as(User $user, \Closure $callback): mixed
    {
        return app(TenantContext::class)->runAs($user->tenant, $callback);
    }

    private function grade(User $user, string $code = 'G5'): Grade
    {
        return $this->as($user, fn () => Grade::create(['code' => $code, 'name' => $code, 'rank' => 5]));
    }

    /**
     * @return array<string, mixed>
     */
    private function bandInput(Grade $grade, array $overrides = []): array
    {
        return [
            'grade_id' => $grade->id, 'country_code' => 'in', 'job_family_id' => null, 'currency' => 'inr',
            'min_salary' => '1500000', 'mid_salary' => '1900000', 'max_salary' => '2300000',
            'effective_from' => '2026-04-01', ...$overrides,
        ];
    }

    public function test_a_compensation_manager_adds_a_band_and_sees_it()
    {
        $user = $this->compManager();
        $grade = $this->grade($user);

        $this->actingAs($user)->post(route('bands.store'), $this->bandInput($grade))->assertSessionHasNoErrors();

        $this->actingAs($user)->get(route('bands.index'))
            ->assertInertia(fn (Assert $page) => $page->component('compensation/Bands')
                ->where('canManage', true)
                ->where('bands.data.0.country_code', 'IN')
                ->where('bands.data.0.currency', 'INR')
                ->where('bands.data.0.mid_salary', '1900000.00')
                ->where('bands.data.0.spread', '53')
                ->where('bands.data.0.state', 'current'));
    }

    public function test_amounts_out_of_order_are_rejected()
    {
        $user = $this->compManager();
        $grade = $this->grade($user);

        $this->actingAs($user)->post(route('bands.store'), $this->bandInput($grade, ['mid_salary' => '2400000']))
            ->assertSessionHasErrors('mid_salary');
    }

    public function test_viewers_can_see_bands_but_not_change_them()
    {
        $viewer = User::factory()->withRole(Roles::FINANCE_APPROVER)->create();
        $grade = $this->grade($viewer);

        $this->actingAs($viewer)->get(route('bands.index'))
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->actingAs($viewer)->post(route('bands.store'), $this->bandInput($grade))->assertForbidden();
        $this->actingAs($viewer)->post(route('rates.store'), ['currency' => 'USD', 'rate' => '85', 'effective_from' => '2026-01-01'])->assertForbidden();
    }

    public function test_people_without_salary_access_cannot_open_bands()
    {
        $manager = User::factory()->withRole(Roles::DEPT_MANAGER)->create();

        $this->actingAs($manager)->get(route('bands.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('rates.index'))->assertForbidden();
    }

    public function test_another_companys_band_cannot_be_changed_or_used()
    {
        $owner = $this->compManager();
        $grade = $this->grade($owner);
        $this->actingAs($owner)->post(route('bands.store'), $this->bandInput($grade));
        $band = $this->as($owner, fn () => SalaryBand::query()->firstOrFail());

        $other = $this->compManager();
        $this->actingAs($other)->delete(route('bands.destroy', $band))->assertNotFound();
        $this->actingAs($other)->post(route('bands.store'), $this->bandInput($grade))->assertSessionHasErrors('grade_id');
        $this->actingAs($other)->get(route('bands.index'))
            ->assertInertia(fn (Assert $page) => $page->has('bands.data', 0));
    }

    public function test_editing_changes_amounts_only()
    {
        $user = $this->compManager();
        $grade = $this->grade($user);
        $this->actingAs($user)->post(route('bands.store'), $this->bandInput($grade));
        $band = $this->as($user, fn () => SalaryBand::query()->firstOrFail());

        $this->actingAs($user)->put(route('bands.update', $band), [
            'currency' => 'INR', 'min_salary' => '1600000', 'mid_salary' => '2000000', 'max_salary' => '2400000',
            'effective_from' => '2020-01-01',
        ])->assertSessionHasNoErrors();

        $band->refresh();
        $this->assertSame('2000000.00', $band->mid_salary);
        $this->assertSame('2026-04-01', $band->effective_from->toDateString());
    }

    public function test_an_upload_saves_everything_or_nothing()
    {
        $user = $this->compManager();
        $this->grade($user);

        $bad = "Grade,Country,Currency,Min,Mid,Max,Effective From\nG5,IN,INR,1500000,1900000,2300000,2026-04-01\nG9,IN,INR,1,2,3,2026-04-01\n";
        $this->actingAs($user)->post(route('bands.upload'), ['file' => UploadedFile::fake()->createWithContent('bands.csv', $bad)])
            ->assertSessionHasErrors('upload.0');
        $this->assertSame(0, $this->as($user, fn () => SalaryBand::query()->count()));

        $good = "Grade,Country,Currency,Min,Mid,Max,Effective From\nG5,IN,INR,1500000,1900000,2300000,2026-04-01\nG5,US,USD,95000,115000,135000,2026-04-01\n";
        $this->actingAs($user)->post(route('bands.upload'), ['file' => UploadedFile::fake()->createWithContent('bands.csv', $good)])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $this->as($user, fn () => SalaryBand::query()->count()));
        $this->assertSame('2026-04-01', $this->as($user, fn () => SalaryBand::query()->firstOrFail()->effective_from->toDateString()));
    }

    public function test_the_template_downloads()
    {
        $this->actingAs($this->compManager())->get(route('bands.template'))
            ->assertOk()->assertDownload('salary-bands-template.csv');
    }

    public function test_exchange_rates_are_saved_but_not_for_the_company_currency()
    {
        $user = $this->compManager();
        $currency = $user->tenant->default_currency;

        $this->actingAs($user)->post(route('rates.store'), ['currency' => strtolower($currency), 'rate' => '1', 'effective_from' => '2026-01-01'])
            ->assertSessionHasErrors('currency');
        $other = $currency === 'GBP' ? 'EUR' : 'GBP';
        $this->actingAs($user)->post(route('rates.store'), ['currency' => strtolower($other), 'rate' => '107.25', 'effective_from' => '2026-01-01'])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)->get(route('rates.index'))
            ->assertInertia(fn (Assert $page) => $page->component('compensation/Rates')
                ->where('rates.0.currency', $other)
                ->where('rates.0.rate', '107.25')
                ->where('rates.0.in_use', true));
    }

    public function test_employee_pages_show_compa_ratio_to_salary_viewers_only()
    {
        $user = $this->compManager();
        $grade = $this->grade($user);
        $this->actingAs($user)->post(route('bands.store'), $this->bandInput($grade, ['effective_from' => '2025-01-01']));
        $employee = $this->as($user, function () use ($grade) {
            $employee = Employee::factory()->create(['grade_id' => $grade->id, 'country_code' => 'IN']);
            EmployeeCompensation::create(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'base_salary' => '1900000', 'currency' => 'INR', 'reason' => 'import']);

            return $employee;
        });

        $this->actingAs($user)->get(route('employees.index'))
            ->assertInertia(fn (Assert $page) => $page->where('employees.data.0.band.compa_ratio', '1.00')
                ->where('employees.data.0.band.label', 'Q3'));
        $this->actingAs($user)->get(route('employees.show', $employee))
            ->assertInertia(fn (Assert $page) => $page->where('bandPosition.compa_ratio', '1.00')
                ->where('bandPosition.penetration', '50.0')
                ->where('bandPosition.band.grade', 'G5'));
    }
}
