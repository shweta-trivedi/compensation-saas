<?php

namespace Tests\Feature\Compensation;

use App\Domain\Compensation\Cycles\ScenarioSimulator;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\CycleScenario;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Compensation\SaveSalaryBand;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Employees\Models\EmployeeRating;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Budget scenarios (C-10). Expected values worked out by hand.
 *
 * Band G5 US 80,000 / 100,000 / 120,000. E1 100,000 (compa 1.00, Q3), E2 80,000 (compa 0.80, Q1),
 * both "Meets", hired 2020 (no proration). Grid Meets: Q3 3%, Q1 5%. Budget 4% + 1% of 180,000
 * = 7,200 + 1,800 = 9,000. Lump sum above max: on.
 */
class ScenarioSimulatorTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $hr;

    private Employee $e1;

    private Employee $e2;

    private Grade $g6;

    private PerformanceRating $meets;

    private ReviewCycle $cycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create(['default_currency' => 'USD']);
        $this->hr = User::factory()->withRole(Roles::HR_ADMIN)->create(['tenant_id' => $this->tenant->id]);

        $this->as(function (): void {
            $g5 = Grade::create(['code' => 'G5', 'name' => 'G5', 'rank' => 5]);
            $this->g6 = Grade::create(['code' => 'G6', 'name' => 'G6', 'rank' => 6]);
            app(SaveSalaryBand::class)->create([
                'grade_id' => $g5->id, 'country_code' => 'US', 'job_family_id' => null, 'currency' => 'USD',
                'min_salary' => '80000', 'mid_salary' => '100000', 'max_salary' => '120000', 'effective_from' => '2026-01-01',
            ]);
            $this->meets = PerformanceRating::create(['label' => 'Meets', 'sort_order' => 1, 'aliases' => []]);
            $manager = Employee::factory()->create();
            $make = function (string $salary) use ($g5, $manager): Employee {
                $e = Employee::factory()->create(['grade_id' => $g5->id, 'country_code' => 'US', 'hire_date' => '2020-01-01', 'manager_id' => $manager->id]);
                EmployeeCompensation::create(['employee_id' => $e->id, 'effective_from' => '2020-01-01', 'base_salary' => $salary, 'currency' => 'USD', 'reason' => 'import']);
                EmployeeRating::create(['employee_id' => $e->id, 'period' => '2026', 'rating' => 'Meets']);

                return $e;
            };
            $this->e1 = $make('100000');
            $this->e2 = $make('80000');

            $this->cycle = ReviewCycle::create([
                'name' => 'Review 2027', 'currency' => 'USD', 'effective_date' => '2027-01-01', 'rating_period' => '2026',
                'merit_budget_percent' => '4', 'promotion_budget_percent' => '1', 'lump_sum_above_max' => true,
            ]);
            foreach ([['q3', '3', '2', '4'], ['q1', '5', '4', '6']] as [$position, $g, $min, $max]) {
                MeritGridCell::create(['review_cycle_id' => $this->cycle->id, 'performance_rating_id' => $this->meets->id, 'position' => $position, 'guideline_percent' => $g, 'min_percent' => $min, 'max_percent' => $max]);
            }
        });

        $this->actingAs($this->hr)->post(route('cycles.launch', $this->cycle))->assertSessionHasNoErrors();
    }

    private function as(\Closure $callback): mixed
    {
        return app(TenantContext::class)->runAs($this->tenant, $callback);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function simulate(array $settings): array
    {
        return $this->as(fn () => (new ScenarioSimulator($this->cycle))->run($settings));
    }

    public function test_a_flat_raise_costs_base_times_percent_and_is_compared_with_the_budget()
    {
        $r = $this->simulate(['merit_mode' => 'flat', 'merit_percent' => '5', 'promotion_mode' => 'none']);

        $this->assertSame(2, $r['people']);
        $this->assertSame('180000.00', $r['payroll']);
        $this->assertSame('9000.00', $r['merit']);          // 5,000 + 4,000
        $this->assertSame('9000.00', $r['total']);
        $this->assertSame('5.00', $r['total_percent']);
        $this->assertSame('189000.00', $r['payroll_after']);
        $this->assertSame('9000.00', $r['budget']['total']);
        $this->assertSame('0.00', $r['budget']['difference']);
        $this->assertSame('0.90', $r['compa_before']);      // (1.00 + 0.80) ÷ 2
        $this->assertSame('0.95', $r['compa_after']);       // (1.05 + 0.84) ÷ 2 = 0.945
        $this->assertSame(0, $r['above_max']);
    }

    public function test_a_raise_past_the_band_max_is_paid_as_a_lump_sum()
    {
        $r = $this->simulate(['merit_mode' => 'flat', 'merit_percent' => '25', 'promotion_mode' => 'none']);

        // E1: 25,000 but only 20,000 room → 5,000 lump sum. E2: 20,000, all recurring.
        $this->assertSame('45000.00', $r['merit']);
        $this->assertSame('5000.00', $r['lump_sum']);
        $this->assertSame('220000.00', $r['payroll_after']);  // 180,000 + 40,000
        $this->assertSame('-36000.00', $r['budget']['difference']);
        $this->assertSame(0, $r['above_max']);                // E1 lands exactly on 120,000
    }

    public function test_grid_and_rating_rules()
    {
        // Grid as is: E1 Q3 3% = 3,000; E2 Q1 5% = 4,000. Twice the grid: 14,000.
        $this->assertSame('7000.00', $this->simulate(['merit_mode' => 'grid', 'grid_factor' => '1', 'promotion_mode' => 'none'])['total']);
        $this->assertSame('14000.00', $this->simulate(['merit_mode' => 'grid', 'grid_factor' => '2', 'promotion_mode' => 'none'])['total']);

        // 4% for "Meets": 4,000 + 3,200.
        $byRating = ['merit_mode' => 'by_rating', 'by_rating' => [(string) $this->meets->id => '4'], 'promotion_mode' => 'none'];
        $this->assertSame('7200.00', $this->simulate($byRating)['total']);
    }

    public function test_the_promotion_model_picks_the_best_rated_lowest_paid_first()
    {
        // 50% of 2 people = 1. Same rating, so the lower compa-ratio: E2. 10% of 80,000.
        $r = $this->simulate(['merit_mode' => 'flat', 'merit_percent' => '0', 'promotion_mode' => 'model', 'promotion_rate' => '50', 'promotion_increase' => '10']);

        $this->assertSame(1, $r['promoted']);
        $this->assertSame('8000.00', $r['promotion']);
        $this->assertSame('8000.00', $r['total']);
    }

    public function test_current_plan_and_planned_promotions_use_what_managers_entered()
    {
        $this->as(function (): void {
            $row = CycleParticipant::query()->where('employee_id', $this->e1->id)->firstOrFail();
            $row->update(['merit_percent' => '3', 'merit_amount' => '3000', 'promotion_amount' => '10000', 'new_grade_id' => $this->g6->id]);
        });

        $current = $this->as(fn () => (new ScenarioSimulator($this->cycle))->current());
        $this->assertSame('13000.00', $current['total']);
        $this->assertSame(1, $current['promoted']);

        // 5% merit for both (9,000) plus the planned 10,000 promotion.
        $r = $this->simulate(['merit_mode' => 'flat', 'merit_percent' => '5', 'promotion_mode' => 'planned']);
        $this->assertSame('19000.00', $r['total']);
    }

    public function test_hr_saves_scenarios_sees_results_and_turns_one_into_the_grid()
    {
        $this->actingAs($this->hr)->post(route('cycles.scenarios.store', $this->cycle), ['name' => 'Flat', 'merit_mode' => 'flat', 'promotion_mode' => 'none'])
            ->assertSessionHasErrors('merit_percent');

        $this->actingAs($this->hr)->post(route('cycles.scenarios.store', $this->cycle), [
            'name' => 'Flat 7%', 'merit_mode' => 'flat', 'merit_percent' => '7.0', 'promotion_mode' => 'none',
        ])->assertRedirect(route('cycles.show', ['cycle' => $this->cycle, 'tab' => 'scenarios']));

        $this->actingAs($this->hr)->get(route('cycles.show', ['cycle' => $this->cycle, 'tab' => 'scenarios']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('simulation.scenarios.0.name', 'Flat 7%')
                ->where('simulation.scenarios.0.settings.merit_percent', '7')
                ->where('simulation.scenarios.0.result.total', '12600.00')   // 7,000 + 5,600
                ->where('simulation.current.total', '0.00'));

        $scenario = $this->as(fn () => CycleScenario::query()->firstOrFail());
        $this->actingAs($this->hr)->post(route('cycles.scenarios.apply', [$this->cycle, $scenario]))
            ->assertRedirect(route('cycles.show', ['cycle' => $this->cycle, 'tab' => 'grid']));

        $cells = $this->as(fn () => MeritGridCell::query()->where('review_cycle_id', $this->cycle->id)->get());
        $this->assertCount(6, $cells); // 1 rating × 6 positions
        $this->assertTrue($cells->every(fn ($c) => (float) $c->guideline_percent === 7.0 && (float) $c->min_percent === 6.0 && (float) $c->max_percent === 8.0));

        $this->actingAs($this->hr)->delete(route('cycles.scenarios.destroy', [$this->cycle, $scenario]))->assertRedirect();
        $this->assertSame(0, $this->as(fn () => CycleScenario::query()->count()));
    }

    public function test_only_cycle_managers_use_scenarios_and_a_scenario_stays_in_its_cycle()
    {
        $manager = User::factory()->withRole(Roles::DEPT_MANAGER)->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($manager)->post(route('cycles.scenarios.store', $this->cycle), ['name' => 'x', 'merit_mode' => 'flat', 'merit_percent' => '5', 'promotion_mode' => 'none'])
            ->assertForbidden();

        $other = $this->as(fn () => ReviewCycle::create(['name' => 'Other', 'currency' => 'USD', 'effective_date' => '2028-01-01']));
        $scenario = $this->as(fn () => CycleScenario::create(['review_cycle_id' => $this->cycle->id, 'name' => 'A', 'settings' => ['merit_mode' => 'flat', 'merit_percent' => '5', 'promotion_mode' => 'none']]));
        $this->actingAs($this->hr)->delete(route('cycles.scenarios.destroy', [$other, $scenario]))->assertNotFound();
    }
}
