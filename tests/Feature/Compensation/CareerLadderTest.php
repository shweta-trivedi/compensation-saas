<?php

namespace Tests\Feature\Compensation;

use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Compensation\SaveSalaryBand;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Career ladder on the employee profile and in the worksheet's promotion panel.
 *
 * US bands: G5 80,000 / 100,000 / 120,000 and G6 110,000 / 130,000 / 150,000; G7 has no band.
 * Subject: Sam Lee, G5 US, 100,000. Others in G5 US: 90,000, 110,000, 120,000 (median 110,000).
 * Not counted: a G5 in GB and a G5 US who has left. Manager: G6 US, 140,000.
 */
class CareerLadderTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Employee $subject;

    private Employee $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create(['default_currency' => 'USD']);

        $this->as(function (): void {
            $g5 = Grade::create(['code' => 'G5', 'name' => 'Analyst', 'rank' => 5]);
            $g6 = Grade::create(['code' => 'G6', 'name' => 'Senior Analyst', 'rank' => 6]);
            Grade::create(['code' => 'G7', 'name' => 'Lead', 'rank' => 7]);

            $band = fn (Grade $g, string $country, string $min, string $mid, string $max) => app(SaveSalaryBand::class)->create([
                'grade_id' => $g->id, 'country_code' => $country, 'job_family_id' => null, 'currency' => 'USD',
                'min_salary' => $min, 'mid_salary' => $mid, 'max_salary' => $max, 'effective_from' => '2026-01-01',
            ]);
            $band($g5, 'US', '80000', '100000', '120000');
            $band($g6, 'US', '110000', '130000', '150000');
            $band($g5, 'GB', '60000', '70000', '80000');

            $make = function (Grade $g, string $country, string $salary, array $extra = []): Employee {
                $e = Employee::factory()->create(['grade_id' => $g->id, 'country_code' => $country, 'hire_date' => '2020-01-01'] + $extra);
                EmployeeCompensation::create(['employee_id' => $e->id, 'effective_from' => '2020-01-01', 'base_salary' => $salary, 'currency' => 'USD', 'reason' => 'import']);

                return $e;
            };

            $this->manager = $make($g6, 'US', '140000', ['email' => 'manager@example.test']);
            $this->subject = $make($g5, 'US', '100000', ['first_name' => 'Sam', 'last_name' => 'Lee', 'manager_id' => $this->manager->id]);
            $make($g5, 'US', '90000', ['first_name' => 'Ann', 'last_name' => 'Bell']);
            $make($g5, 'US', '110000');
            $make($g5, 'US', '120000');
            $make($g5, 'GB', '70000');
            $make($g5, 'US', '200000', ['status' => 'terminated', 'termination_date' => '2026-06-30']);
        });
    }

    private function as(\Closure $callback): mixed
    {
        return app(TenantContext::class)->runAs($this->tenant, $callback);
    }

    private function launchedCycle(User $hr): ReviewCycle
    {
        $cycle = $this->as(function (): ReviewCycle {
            $cycle = ReviewCycle::create([
                'name' => 'Review 2027', 'currency' => 'USD', 'effective_date' => '2027-01-01', 'rating_period' => '2026',
                'merit_budget_percent' => '4', 'promotion_budget_percent' => '1', 'lump_sum_above_max' => false,
            ]);
            $meets = PerformanceRating::create(['label' => 'Meets', 'sort_order' => 1, 'aliases' => []]);
            MeritGridCell::create(['review_cycle_id' => $cycle->id, 'performance_rating_id' => $meets->id, 'position' => 'q2', 'guideline_percent' => '3', 'min_percent' => '2', 'max_percent' => '4']);

            return $cycle;
        });
        $this->actingAs($hr)->post(route('cycles.launch', $cycle))->assertSessionHasNoErrors();

        return $cycle;
    }

    private function user(string $role, string $email): User
    {
        return User::factory()->withRole($role)->create(['tenant_id' => $this->tenant->id, 'email' => $email]);
    }

    public function test_the_profile_shows_each_banded_grade_with_its_range_and_the_people_in_it()
    {
        $hr = $this->user(Roles::HR_ADMIN, 'hr@example.test');

        $this->actingAs($hr)->get(route('employees.show', $this->subject))
            ->assertInertia(fn (Assert $page) => $page
                ->where('ladder.currency', 'USD')
                ->where('ladder.salary', '100000.00')
                ->where('ladder.show_people', true)
                ->has('ladder.rows', 2)                        // G7 has no band
                ->where('ladder.rows.0.code', 'G5')            // junior first
                ->where('ladder.rows.0.min', '80000.00')
                ->where('ladder.rows.0.mid', '100000.00')
                ->where('ladder.rows.0.max', '120000.00')
                ->where('ladder.rows.0.peer_count', 3)          // not Sam, not GB, not the leaver
                ->where('ladder.rows.0.peer_median', '110000.00')
                ->where('ladder.rows.0.peers.0.initials', 'AB')
                ->where('ladder.rows.0.peers.0.salary', '90000.00')
                ->where('ladder.rows.1.code', 'G6')
                ->where('ladder.rows.1.peer_count', 1)
                ->where('ladder.rows.1.peer_median', '140000.00'));
    }

    public function test_people_who_cannot_see_salaries_get_no_ladder_on_the_profile()
    {
        $manager = $this->user(Roles::DEPT_MANAGER, 'manager@example.test');

        $this->actingAs($manager)->get(route('employees.show', $this->subject))
            ->assertInertia(fn (Assert $page) => $page->where('ladder', null));
    }

    public function test_in_the_worksheet_a_manager_sees_grade_medians_but_never_single_salaries()
    {
        $hr = $this->user(Roles::HR_ADMIN, 'hr@example.test');
        $cycle = $this->launchedCycle($hr);
        $row = $this->as(fn () => CycleParticipant::query()->where('employee_id', $this->subject->id)->firstOrFail());

        $manager = $this->user(Roles::DEPT_MANAGER, 'manager@example.test');
        $this->actingAs($manager)->get(route('worksheet.show', ['cycle' => $cycle, 'ladder' => $row->id]))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('ladder', fn (Assert $page) => $page
                ->where('ladder.participant_id', $row->id)
                ->where('ladder.show_people', false)
                ->where('ladder.rows.0.peers', [])
                ->where('ladder.rows.0.peer_median', '110000.00')   // 3 people: enough to show a median
                ->where('ladder.rows.1.peer_median', null)));       // 1 person: would reveal their pay
    }

    public function test_someone_who_cannot_see_the_row_gets_no_ladder()
    {
        $hr = $this->user(Roles::HR_ADMIN, 'hr@example.test');
        $cycle = $this->launchedCycle($hr);
        $row = $this->as(fn () => CycleParticipant::query()->where('employee_id', $this->subject->id)->firstOrFail());

        $stranger = $this->user(Roles::DEPT_MANAGER, 'someone.else@example.test');
        $this->actingAs($stranger)->get(route('worksheet.show', ['cycle' => $cycle, 'ladder' => $row->id]))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('ladder', fn (Assert $page) => $page
                ->where('ladder', null)));
    }
}
