<?php

namespace Tests\Feature\Compensation;

use App\Domain\Compensation\Cycles\CycleStatus;
use App\Domain\Compensation\Models\CycleBudget;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Employees\Models\EmployeeRating;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CycleScreensTest extends TestCase
{
    use RefreshDatabase;

    private function hr(): User
    {
        return User::factory()->withRole(Roles::HR_ADMIN)->create();
    }

    private function as(User $user, \Closure $callback): mixed
    {
        return app(TenantContext::class)->runAs($user->tenant, $callback);
    }

    private function employeeWithSalary(User $user, array $attributes = [], ?string $rating = null): Employee
    {
        return $this->as($user, function () use ($attributes, $rating) {
            $employee = Employee::factory()->create(['hire_date' => '2020-01-01', ...$attributes]);
            EmployeeCompensation::create(['employee_id' => $employee->id, 'effective_from' => '2020-01-01', 'base_salary' => '100000', 'currency' => 'USD', 'reason' => 'import']);
            if ($rating !== null) {
                EmployeeRating::create(['employee_id' => $employee->id, 'period' => '2026', 'rating' => $rating]);
            }

            return $employee;
        });
    }

    private function draft(User $user): ReviewCycle
    {
        $this->actingAs($user)->post(route('cycles.store'), ['name' => 'Annual review 2027', 'effective_date' => '2027-04-01'])
            ->assertRedirect();

        return $this->as($user, fn () => ReviewCycle::query()->latest('id')->firstOrFail());
    }

    public function test_the_rating_scale_is_managed_and_matches_imported_text()
    {
        $hr = $this->hr();
        $this->employeeWithSalary($hr, rating: 'EE');
        $this->employeeWithSalary($hr, rating: 'Meets');

        $this->actingAs($hr)->post(route('ratings.store'), ['label' => 'Exceeds expectations', 'aliases' => 'Exceeds, EE'])->assertSessionHasNoErrors();
        $this->actingAs($hr)->post(route('ratings.store'), ['label' => 'Meets expectations'])->assertSessionHasNoErrors();
        $this->actingAs($hr)->post(route('ratings.store'), ['label' => 'Something', 'aliases' => 'ee'])->assertSessionHasErrors('aliases');

        $meets = $this->as($hr, fn () => PerformanceRating::query()->where('label', 'Meets expectations')->firstOrFail());

        $this->actingAs($hr)->get(route('ratings.index'))
            ->assertInertia(fn (Assert $page) => $page->component('compensation/Ratings')
                ->where('ratings.0.label', 'Exceeds expectations')
                ->where('ratings.0.employees', 1)
                ->where('unmatched.0.text', 'Meets'));

        $this->actingAs($hr)->post(route('ratings.alias', $meets), ['text' => 'Meets']);
        $this->actingAs($hr)->post(route('ratings.move', $meets), ['direction' => 'up']);

        $this->actingAs($hr)->get(route('ratings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('ratings.0.label', 'Meets expectations')
                ->where('ratings.0.employees', 1)
                ->has('unmatched', 0));
    }

    public function test_a_cycle_is_set_up_launched_and_budgeted()
    {
        $hr = $this->hr();
        $manager = $this->as($hr, fn () => Employee::factory()->create());
        $this->employeeWithSalary($hr, ['manager_id' => $manager->id], 'Meets');
        $this->employeeWithSalary($hr, ['manager_id' => $manager->id, 'hire_date' => '2027-03-01'], 'Meets');
        $this->actingAs($hr)->post(route('ratings.store'), ['label' => 'Meets']);
        $meets = $this->as($hr, fn () => PerformanceRating::query()->firstOrFail());

        $cycle = $this->draft($hr);
        $this->assertSame('2027-01-01', $cycle->eligibility_cutoff?->toDateString()); // effective date − 3 months
        $this->assertSame('2026', $cycle->rating_period);

        $this->actingAs($hr)->get(route('cycles.show', $cycle))
            ->assertInertia(fn (Assert $page) => $page->component('compensation/cycles/Show')
                ->where('summary.eligible', 1)
                ->where('summary.preview', true)
                ->where('summary.ineligible', 2)
                ->where('summary.reasons.Hired after the cut-off', 1)
                ->where('summary.reasons.No salary', 1)); // the manager has no salary record

        // Launch needs a grid.
        $this->actingAs($hr)->post(route('cycles.launch', $cycle))->assertSessionHasErrors('launch');

        $this->actingAs($hr)->put(route('cycles.grid', $cycle), ['cells' => [
            ['rating_id' => $meets->id, 'position' => 'q2', 'guideline' => '3', 'min' => '4', 'max' => '5'],
        ]])->assertSessionHasErrors('cells.0');
        $this->actingAs($hr)->put(route('cycles.grid', $cycle), ['cells' => [
            ['rating_id' => $meets->id, 'position' => 'q2', 'guideline' => '3', 'min' => '2', 'max' => '4'],
            ['rating_id' => $meets->id, 'position' => 'q3', 'guideline' => '2.5', 'min' => null, 'max' => null],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->as($hr, fn () => MeritGridCell::query()->count()));

        $this->actingAs($hr)->put(route('cycles.update', $cycle), [
            'name' => 'Annual review 2027', 'effective_date' => '2027-04-01', 'rating_period' => '2026',
            'eligibility_cutoff' => '2026-12-31', 'proration' => false, 'lump_sum_above_max' => true, 'finance_approval' => true,
            'merit_budget_percent' => '4', 'promotion_budget_percent' => '1', 'filters' => [],
        ])->assertSessionHasNoErrors();

        $this->actingAs($hr)->post(route('cycles.launch', $cycle))->assertRedirect();
        $cycle->refresh();
        $this->assertSame(CycleStatus::Open, $cycle->status);
        $this->assertSame(3, $this->as($hr, fn () => CycleParticipant::query()->where('review_cycle_id', $cycle->id)->count())); // incl. the manager, not eligible

        // Tenant default currency is USD: 100,000 × 4% = 4,000 merit budget.
        $this->actingAs($hr)->get(route('cycles.show', ['cycle' => $cycle, 'tab' => 'budget']))
            ->assertInertia(fn (Assert $page) => $page->where('budget.totals.merit_budget', '4000.00')
                ->where('budget.rows.0.manager_id', $manager->id));

        $this->actingAs($hr)->put(route('cycles.budget', $cycle), ['manager_id' => $manager->id, 'pool' => 'merit', 'amount' => '5000'])->assertSessionHasNoErrors();
        $this->assertSame('5000.00', $this->as($hr, fn () => CycleBudget::query()->firstOrFail()->amount));
        $this->actingAs($hr)->put(route('cycles.budget', $cycle), ['manager_id' => $manager->id, 'pool' => 'merit', 'amount' => null]);
        $this->assertSame(0, $this->as($hr, fn () => CycleBudget::query()->count()));

        $this->actingAs($hr)->get(route('cycles.show', ['cycle' => $cycle, 'tab' => 'participants', 'show' => 'all']))
            ->assertInertia(fn (Assert $page) => $page->has('participants.data', 3));
        $this->actingAs($hr)->get(route('cycles.show', ['cycle' => $cycle, 'tab' => 'history']))
            ->assertInertia(fn (Assert $page) => $page->where('events.0.action', 'budget'));

        // An open cycle cannot be launched again or deleted.
        $this->actingAs($hr)->post(route('cycles.launch', $cycle))->assertStatus(422);
        $this->actingAs($hr)->delete(route('cycles.destroy', $cycle))->assertStatus(422);
        $this->actingAs($hr)->post(route('cycles.refresh', $cycle))->assertSessionHasNoErrors();
    }

    public function test_cycles_need_the_cycles_permission_and_stay_in_their_company()
    {
        $hr = $this->hr();
        $cycle = $this->draft($hr);

        $manager = User::factory()->withRole(Roles::DEPT_MANAGER)->create();
        $this->actingAs($manager)->get(route('cycles.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('ratings.index'))->assertForbidden();

        $this->actingAs($this->hr())->get(route('cycles.show', $cycle))->assertNotFound();
        $this->actingAs($this->hr())->delete(route('cycles.destroy', $cycle))->assertNotFound();
    }

    public function test_a_draft_can_be_deleted()
    {
        $hr = $this->hr();
        $cycle = $this->draft($hr);

        $this->actingAs($hr)->delete(route('cycles.destroy', $cycle))->assertRedirect(route('cycles.index'));
        $this->assertSame(0, $this->as($hr, fn () => ReviewCycle::query()->count()));
    }
}
