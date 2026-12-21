<?php

namespace Tests\Feature\Compensation;

use App\Domain\Compensation\Cycles\BudgetReport;
use App\Domain\Compensation\Cycles\CycleStatus;
use App\Domain\Compensation\Cycles\MeritGrid;
use App\Domain\Compensation\Cycles\ParticipantSync;
use App\Domain\Compensation\Cycles\Proration;
use App\Domain\Compensation\Models\CycleBudget;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\ExchangeRate;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Compensation\SaveSalaryBand;
use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Employees\Models\EmployeeRating;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Expected values worked out by hand (C-15).
 */
class CycleSetupTest extends TestCase
{
    use RefreshDatabase;

    private Grade $grade;

    protected function setUp(): void
    {
        parent::setUp();
        app(TenantContext::class)->set(Tenant::factory()->create(['default_currency' => 'INR']));
        $this->grade = Grade::create(['code' => 'G5', 'name' => 'G5', 'rank' => 5]);
        ExchangeRate::create(['currency' => 'USD', 'rate' => '85', 'effective_from' => '2020-01-01']);
    }

    private function cycle(array $attributes = []): ReviewCycle
    {
        return ReviewCycle::create([
            'name' => 'Annual review 2027', 'currency' => 'INR', 'effective_date' => '2027-01-01',
            'rating_period' => '2026', 'eligibility_cutoff' => '2026-09-30',
            'merit_budget_percent' => '4', 'promotion_budget_percent' => '1', ...$attributes,
        ]);
    }

    private function employee(?string $salary, string $currency = 'INR', array $attributes = [], ?string $rating = null): Employee
    {
        $employee = Employee::factory()->create([
            'grade_id' => $this->grade->id, 'country_code' => 'IN', 'hire_date' => '2020-01-01', ...$attributes,
        ]);
        if ($salary !== null) {
            EmployeeCompensation::create(['employee_id' => $employee->id, 'effective_from' => '2020-01-01', 'base_salary' => $salary, 'currency' => $currency, 'reason' => 'import']);
        }
        if ($rating !== null) {
            EmployeeRating::create(['employee_id' => $employee->id, 'period' => '2026', 'rating' => $rating]);
        }

        return $employee;
    }

    public function test_proration_is_days_in_the_period_over_the_whole_period()
    {
        $start = CarbonImmutable::parse('2026-01-01');
        $effective = CarbonImmutable::parse('2027-01-01'); // 365 days

        // Hired 2 July 2026: 183 days to 1 Jan 2027 → 183 ÷ 365 = 0.50137 → 0.5014
        $this->assertSame('0.5014', Proration::factor(CarbonImmutable::parse('2026-07-02'), $start, $effective));
        $this->assertSame('1.0000', Proration::factor(CarbonImmutable::parse('2019-05-01'), $start, $effective));
        $this->assertSame('1.0000', Proration::factor(null, $start, $effective));
        $this->assertSame('0.0000', Proration::factor(CarbonImmutable::parse('2027-02-01'), $start, $effective));
    }

    public function test_eligibility_and_snapshot()
    {
        $exceeds = PerformanceRating::create(['label' => 'Exceeds expectations', 'sort_order' => 1, 'aliases' => ['Exceeds', '4']]);
        app(SaveSalaryBand::class)->create([
            'grade_id' => $this->grade->id, 'country_code' => 'IN', 'job_family_id' => null, 'currency' => 'INR',
            'min_salary' => '80000', 'mid_salary' => '100000', 'max_salary' => '120000', 'effective_from' => '2027-01-01',
        ]);

        $boss = $this->employee(null);
        $ok = $this->employee('100000', 'INR', ['manager_id' => $boss->id, 'approver_1_id' => $boss->id], rating: '  exceeds ');
        $this->employee('100000', 'INR', ['status' => EmployeeStatus::OnLeave]);
        $this->employee('100000', 'INR', ['hire_date' => '2026-10-01']);
        $this->employee('100000', 'INR', ['status' => EmployeeStatus::Terminated]);
        $busy = $this->employee('100000');

        $other = $this->cycle(['name' => 'Other', 'status' => CycleStatus::Open]);
        CycleParticipant::create(['review_cycle_id' => $other->id, 'employee_id' => $busy->id, 'eligible' => true]);

        $cycle = $this->cycle();
        $preview = app(ParticipantSync::class)->sync($cycle, dryRun: true);
        $this->assertSame(0, CycleParticipant::query()->where('review_cycle_id', $cycle->id)->count());

        $result = app(ParticipantSync::class)->sync($cycle);
        $this->assertSame($preview, $result);
        $this->assertSame(1, $result['eligible']);           // $ok
        $this->assertSame(5, $result['added']);              // terminated is out of scope
        // Key order does not matter for assertEquals.
        $this->assertEquals(['Not active' => 1, 'Hired after the cut-off' => 1, 'No salary' => 1, 'In another open cycle' => 1], $result['reasons']);

        $row = CycleParticipant::query()->where('review_cycle_id', $cycle->id)->where('employee_id', $ok->id)->firstOrFail();
        $this->assertSame($boss->id, $row->manager_employee_id);
        $this->assertSame($boss->id, $row->approver_1_employee_id);
        $this->assertSame('100000.00', $row->base_salary);
        $this->assertSame('1.00000000', $row->fx_rate);
        $this->assertSame('1.00', $row->compa_ratio);       // band effective on the cycle date is used
        $this->assertSame('q3', $row->position);
        $this->assertSame($exceeds->id, $row->performance_rating_id);
        $this->assertSame('1.0000', $row->proration_factor);
    }

    public function test_refresh_keeps_worked_rows_and_drops_untouched_rows_out_of_scope()
    {
        $kept = $this->employee('100000');
        $changed = $this->employee('100000');
        $leaving = $this->employee('100000');
        $cycle = $this->cycle();
        app(ParticipantSync::class)->sync($cycle);

        CycleParticipant::query()->where('employee_id', $kept->id)->update(['merit_amount' => '3000', 'touched_at' => now()]);
        EmployeeCompensation::query()->where('employee_id', $changed->id)->update(['base_salary' => '110000']);
        EmployeeCompensation::query()->where('employee_id', $kept->id)->update(['base_salary' => '999999']);
        $leaving->update(['status' => EmployeeStatus::Terminated]);
        $newcomer = $this->employee('90000');

        $result = app(ParticipantSync::class)->sync($cycle);

        $this->assertSame(['added' => 1, 'updated' => 1, 'removed' => 1, 'kept' => 1], array_intersect_key($result, array_flip(['added', 'updated', 'removed', 'kept'])));
        $rows = CycleParticipant::query()->where('review_cycle_id', $cycle->id)->get()->keyBy('employee_id');
        $this->assertSame('100000.00', $rows[$kept->id]->base_salary);
        $this->assertSame('110000.00', $rows[$changed->id]->base_salary);
        $this->assertTrue($rows->has($newcomer->id));
        $this->assertFalse($rows->has($leaving->id));
    }

    public function test_the_grid_guideline_is_prorated()
    {
        $meets = PerformanceRating::create(['label' => 'Meets', 'sort_order' => 2, 'aliases' => []]);
        $cycle = $this->cycle(['proration' => true, 'proration_start' => '2026-01-01', 'eligibility_cutoff' => null]);
        MeritGridCell::create(['review_cycle_id' => $cycle->id, 'performance_rating_id' => $meets->id, 'position' => 'q2', 'guideline_percent' => '4', 'min_percent' => '2', 'max_percent' => '6']);

        $row = new CycleParticipant(['performance_rating_id' => $meets->id, 'position' => 'q2', 'proration_factor' => '0.5014']);

        // 4 × 0.5014 = 2.0056 → 2.01; 2 × 0.5014 = 1.0028 → 1.00; 6 × 0.5014 = 3.0084 → 3.01
        $this->assertSame(['guideline' => '2.01', 'min' => '1.00', 'max' => '3.01'], (new MeritGrid($cycle))->guidelineFor($row));
        $this->assertNull((new MeritGrid($cycle))->guidelineFor(new CycleParticipant(['performance_rating_id' => $meets->id, 'position' => 'q4', 'proration_factor' => '1'])));
    }

    public function test_budgets_per_manager_with_override_spend_and_roll_up()
    {
        $senior = $this->employee(null);
        $manager = $this->employee(null, 'INR', ['manager_id' => $senior->id]);
        $inr = $this->employee('100000', 'INR', ['manager_id' => $manager->id]);
        $usd = $this->employee('50000', 'USD', ['manager_id' => $manager->id]);
        $this->employee('200000', 'INR'); // no manager

        $cycle = $this->cycle();
        app(ParticipantSync::class)->sync($cycle);
        CycleParticipant::query()->where('employee_id', $inr->id)->update(['merit_amount' => '4000']);
        CycleParticipant::query()->where('employee_id', $usd->id)->update(['merit_amount' => '2000', 'lump_sum_amount' => '500', 'promotion_amount' => '1000']);

        // Base: 100,000 + 50,000 × 85 = 4,350,000 INR. Merit 4% = 174,000.00; promotion 1% = 43,500.00
        // Spent: merit 4,000 + 2,000 × 85 = 174,000.00 (the 500 lump sum is part of the 2,000); promotion 1,000 × 85 = 85,000.00
        $report = new BudgetReport($cycle);
        $row = $report->forManager($manager->id);
        $this->assertSame('4350000.00', $row['base']);
        $this->assertSame('174000.00', $row['merit']['budget']);
        $this->assertSame('43500.00', $row['promotion']['budget']);
        $this->assertSame('174000.00', $row['merit']['spent']);
        $this->assertSame('85000.00', $row['promotion']['spent']);

        // The senior manager has no direct participants but sees the roll-up.
        $this->assertSame('174000.00', $report->forManager($senior->id)['rollup']['merit_budget']);
        $this->assertSame(2, $report->forManager($senior->id)['rollup']['people']);

        CycleBudget::create(['review_cycle_id' => $cycle->id, 'manager_employee_id' => $manager->id, 'pool' => 'merit', 'amount' => '200000']);
        $report = new BudgetReport($cycle);
        $this->assertTrue($report->forManager($manager->id)['merit']['overridden']);
        $this->assertSame('200000.00', $report->forManager($senior->id)['rollup']['merit_budget']);

        // No-manager group: 200,000 × 4% = 8,000. Company: 200,000 + 8,000 = 208,000
        $this->assertSame('8000.00', $report->forManager(null)['merit']['budget']);
        $this->assertSame('208000.00', $report->totals()['merit_budget']);
        $this->assertSame([$senior->id, $manager->id, null], array_column($report->rows(), 'manager_id'));
    }
}
