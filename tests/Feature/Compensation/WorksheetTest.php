<?php

namespace Tests\Feature\Compensation;

use App\Domain\Compensation\Cycles\ParticipantStatus;
use App\Domain\Compensation\Cycles\Recommender;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Compensation\SaveSalaryBand;
use App\Domain\Employees\CompensationReason;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Employees\Models\EmployeeRating;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Tests\TestCase;

/**
 * Worksheet, policy checks, approvals and close. Expected values worked out by hand (C-15).
 *
 * Band G5 US: 80,000 / 100,000 / 120,000 USD. Band G6 US: 100,000 / 125,000 / 150,000 USD.
 * E1: 100,000 USD (Q3), approver 1 = A. E2: 80,000 USD (Q1), no approvers. Both report to M.
 * Grid "Meets": Q3 3% (2–4), Q1 5% (4–6). Budget: merit 4%, promotion 1% of 180,000.
 */
class WorksheetTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $hr;

    private User $managerUser;

    private User $approverUser;

    private User $financeUser;

    private Employee $e1;

    private Employee $e2;

    private Grade $g6;

    private ReviewCycle $cycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create(['default_currency' => 'USD']);
        $this->hr = $this->user(Roles::HR_ADMIN, 'hr@example.test');
        $this->managerUser = $this->user(Roles::DEPT_MANAGER, 'Manager@Example.test');
        $this->approverUser = $this->user(Roles::DEPT_MANAGER, 'approver@example.test');
        $this->financeUser = $this->user(Roles::FINANCE_APPROVER, 'finance@example.test');

        $this->as(function (): void {
            $g5 = Grade::create(['code' => 'G5', 'name' => 'G5', 'rank' => 5]);
            $this->g6 = Grade::create(['code' => 'G6', 'name' => 'G6', 'rank' => 6]);
            foreach ([[$g5, '80000', '100000', '120000'], [$this->g6, '100000', '125000', '150000']] as [$grade, $min, $mid, $max]) {
                app(SaveSalaryBand::class)->create([
                    'grade_id' => $grade->id, 'country_code' => 'US', 'job_family_id' => null, 'currency' => 'USD',
                    'min_salary' => $min, 'mid_salary' => $mid, 'max_salary' => $max, 'effective_from' => '2026-01-01',
                ]);
            }
            $meets = PerformanceRating::create(['label' => 'Meets', 'sort_order' => 1, 'aliases' => []]);

            $manager = Employee::factory()->create(['email' => 'manager@example.test']);
            $approver = Employee::factory()->create(['email' => 'approver@example.test']);
            $make = function (string $salary, ?int $approverId) use ($g5, $manager): Employee {
                $e = Employee::factory()->create([
                    'grade_id' => $g5->id, 'country_code' => 'US', 'hire_date' => '2020-01-01',
                    'manager_id' => $manager->id, 'approver_1_id' => $approverId,
                ]);
                EmployeeCompensation::create(['employee_id' => $e->id, 'effective_from' => '2020-01-01', 'base_salary' => $salary, 'currency' => 'USD', 'reason' => 'import', 'variable_target_percent' => '10']);
                EmployeeRating::create(['employee_id' => $e->id, 'period' => '2026', 'rating' => 'Meets']);

                return $e;
            };
            $this->e1 = $make('100000', $approver->id);
            $this->e2 = $make('80000', null);

            $this->cycle = ReviewCycle::create([
                'name' => 'Annual review 2027', 'currency' => 'USD', 'effective_date' => '2027-01-01', 'rating_period' => '2026',
                'merit_budget_percent' => '4', 'promotion_budget_percent' => '1', 'lump_sum_above_max' => true, 'finance_approval' => true,
            ]);
            MeritGridCell::create(['review_cycle_id' => $this->cycle->id, 'performance_rating_id' => $meets->id, 'position' => 'q3', 'guideline_percent' => '3', 'min_percent' => '2', 'max_percent' => '4']);
            MeritGridCell::create(['review_cycle_id' => $this->cycle->id, 'performance_rating_id' => $meets->id, 'position' => 'q1', 'guideline_percent' => '5', 'min_percent' => '4', 'max_percent' => '6']);
        });

        $this->actingAs($this->hr)->post(route('cycles.launch', $this->cycle))->assertSessionHasNoErrors();
    }

    private function user(string $role, string $email): User
    {
        return User::factory()->withRole($role)->create(['tenant_id' => $this->tenant->id, 'email' => $email]);
    }

    private function as(\Closure $callback): mixed
    {
        return app(TenantContext::class)->runAs($this->tenant, $callback);
    }

    private function row(Employee $employee): CycleParticipant
    {
        return $this->as(fn () => CycleParticipant::query()->where('employee_id', $employee->id)->firstOrFail());
    }

    private function save(User $user, Employee $employee, array $data): TestResponse
    {
        return $this->actingAs($user)->put(route('worksheet.save', [$this->cycle, $this->row($employee)]), $data);
    }

    public function test_a_manager_sees_their_team_with_salaries_and_nobody_else_can_edit()
    {
        $this->assertFalse($this->managerUser->can('salaries.view'));

        $this->actingAs($this->managerUser)->get(route('worksheet.show', $this->cycle))
            ->assertInertia(fn (Assert $page) => $page->component('compensation/Worksheet')
                ->where('view', 'team')
                ->has('rows.data', 2)
                ->where('rows.data.0.salary', fn ($v) => in_array($v, ['100000.00', '80000.00'], true))
                ->where('budget.merit.budget', '7200.00')       // 180,000 × 4%
                ->where('budget.promotion.budget', '1800.00')); // 180,000 × 1%

        $this->actingAs($this->approverUser)->get(route('worksheet.show', $this->cycle))
            ->assertInertia(fn (Assert $page) => $page->has('rows.data', 0));
        $this->save($this->approverUser, $this->e1, ['merit_percent' => '3'])->assertForbidden();
        $this->save($this->financeUser, $this->e1, ['merit_percent' => '3'])->assertForbidden();

        $outsider = User::factory()->withRole(Roles::HR_ADMIN)->create();
        $this->actingAs($outsider)->get(route('worksheet.show', $this->cycle))->assertNotFound();
    }

    public function test_merit_lump_sum_promotion_and_policy_flags()
    {
        // 3% of 100,000 = 3,000 → 103,000, inside the guideline 2–4%.
        $this->save($this->managerUser, $this->e1, ['merit_percent' => '3'])->assertSessionHasNoErrors();
        $row = $this->row($this->e1);
        $this->assertSame(['3000.00', '103000.00', []], [$row->merit_amount, $row->new_salary, $row->flags]);
        $this->assertSame(ParticipantStatus::Draft, $row->status);

        // Amount → %: 2,500 ÷ 100,000 = 2.5%
        $this->save($this->managerUser, $this->e1, ['merit_percent' => null, 'merit_amount' => '2500'])->assertSessionHasNoErrors();
        $this->assertSame('2.500', $this->row($this->e1)->merit_percent);

        // 25% = 25,000, but only 20,000 fits below the 120,000 maximum: 5,000 is paid as a lump sum.
        $this->save($this->managerUser, $this->e1, ['merit_percent' => '25'])->assertSessionHasNoErrors();
        $row = $this->row($this->e1);
        $this->assertSame(['25000.00', '5000.00', '120000.00'], [$row->merit_amount, $row->lump_sum_amount, $row->new_salary]);
        $this->assertSame([Recommender::OUTSIDE_GUIDELINE], $row->flags);

        // A market adjustment above the maximum is flagged.
        $this->save($this->managerUser, $this->e1, ['merit_percent' => '3', 'adjustment_amount' => '20000'])->assertSessionHasNoErrors();
        $this->assertSame(['123000.00', [Recommender::ABOVE_MAX]], [$this->row($this->e1)->new_salary, $this->row($this->e1)->flags]);

        // A promotion needs a new grade; G6's maximum (150,000) then applies.
        $this->save($this->managerUser, $this->e1, ['adjustment_amount' => null, 'promotion_amount' => '15000'])->assertSessionHasErrors('new_grade_id');
        $this->save($this->managerUser, $this->e1, ['adjustment_amount' => null, 'promotion_amount' => '15000', 'new_grade_id' => $this->g6->id])->assertSessionHasNoErrors();
        $this->assertSame(['118000.00', []], [$this->row($this->e1)->new_salary, $this->row($this->e1)->flags]);

        $this->save($this->managerUser, $this->e1, ['merit_amount' => '-5', 'merit_percent' => null])->assertSessionHasErrors('merit_amount');
    }

    public function test_submit_approve_send_back_and_close()
    {
        $this->save($this->managerUser, $this->e1, ['merit_percent' => '3']);
        // 3% of 80,000 = 2,400: below the 4–6% range. The team uses 3,000 + 2,400 = 5,400 of 7,200.
        $this->save($this->managerUser, $this->e2, ['merit_percent' => '3']);

        $this->actingAs($this->managerUser)->post(route('worksheet.submit', $this->cycle), ['view' => 'team'])->assertSessionHasNoErrors();
        $e1 = $this->row($this->e1);
        $e2 = $this->row($this->e2);
        $this->assertSame(ParticipantStatus::Submitted, $e1->status);
        $this->assertSame(['approver', 'finance', 'hr'], array_column($e1->approval_steps, 'kind'));
        $this->assertSame(ParticipantStatus::Draft, $e2->status, 'needs a comment');
        $this->assertTrue(Recommender::needsComment($e2));

        $this->save($this->managerUser, $this->e2, ['comment' => 'Retention risk; agreed with HR.']);
        $this->actingAs($this->managerUser)->post(route('worksheet.submit', $this->cycle), ['view' => 'team', 'ids' => [$e2->id]]);
        $e2 = $this->row($this->e2);
        $this->assertSame(ParticipantStatus::Submitted, $e2->status);
        $this->assertSame([Recommender::OUTSIDE_GUIDELINE], $e2->flags);
        $this->assertSame(['finance', 'hr'], array_column($e2->approval_steps, 'kind'));

        // The approver sees only E1, and their approval moves it to Finance.
        $this->actingAs($this->approverUser)->get(route('worksheet.show', [$this->cycle, 'view' => 'approvals']))
            ->assertInertia(fn (Assert $page) => $page->has('rows.data', 1)->where('rows.data.0.id', $e1->id));
        $this->actingAs($this->approverUser)->post(route('worksheet.approve', $this->cycle), ['view' => 'approvals'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->row($this->e1)->step);

        // Finance approves both; HR sends E2 back, then the manager fixes it.
        $this->actingAs($this->financeUser)->post(route('worksheet.approve', $this->cycle), ['view' => 'approvals']);
        $this->assertSame(2, $this->row($this->e1)->step);
        $this->actingAs($this->hr)->post(route('worksheet.send-back', $this->cycle), ['view' => 'approvals', 'ids' => [$e2->id], 'comment' => ''])->assertSessionHasErrors('comment');
        $this->actingAs($this->hr)->post(route('worksheet.send-back', $this->cycle), ['view' => 'approvals', 'ids' => [$e2->id], 'comment' => 'Stay within 6%.']);
        $this->assertSame(ParticipantStatus::Draft, $this->row($this->e2)->status);

        // Closing is refused while E2 is in draft.
        $this->actingAs($this->hr)->post(route('cycles.close', $this->cycle))->assertSessionHasErrors('close');

        // E2: 6% merit + promotion to G6 of 10,000 → 80,000 + 4,800 + 10,000 = 94,800.
        $this->save($this->managerUser, $this->e2, ['merit_percent' => '6', 'promotion_amount' => '10000', 'new_grade_id' => $this->g6->id]);
        $this->assertSame('94800.00', $this->row($this->e2)->new_salary);
        $this->actingAs($this->managerUser)->post(route('worksheet.submit', $this->cycle), ['view' => 'team']);
        // Merit 3,000 + 4,800 = 7,800 > 7,200 and promotion 10,000 > 1,800: over budget, but the comment is there.
        $this->assertSame([Recommender::OVER_BUDGET], $this->row($this->e2)->flags);
        $this->assertSame(ParticipantStatus::Submitted, $this->row($this->e2)->status);
        $this->actingAs($this->financeUser)->post(route('worksheet.approve', $this->cycle), ['view' => 'approvals']);
        $this->actingAs($this->hr)->post(route('worksheet.approve', $this->cycle), ['view' => 'approvals']);
        $this->assertSame(ParticipantStatus::Approved, $this->row($this->e1)->status);
        $this->assertSame(ParticipantStatus::Approved, $this->row($this->e2)->status);

        // Approved rows cannot be changed by the manager any more.
        $this->save($this->managerUser, $this->e1, ['merit_percent' => '4'])->assertForbidden();

        $this->actingAs($this->hr)->post(route('cycles.close', $this->cycle))->assertSessionHasNoErrors();

        $this->as(function (): void {
            $history = EmployeeCompensation::query()->where('employee_id', $this->e1->id)->orderBy('effective_from')->get();
            $this->assertSame('2026-12-31', $history[0]->effective_to?->toDateString());
            $this->assertSame(['2027-01-01', '103000.00', CompensationReason::Merit, '10.00'], [
                $history[1]->effective_from->toDateString(), $history[1]->base_salary, $history[1]->reason, $history[1]->variable_target_percent,
            ]);

            $e2 = EmployeeCompensation::query()->where('employee_id', $this->e2->id)->whereNull('effective_to')->firstOrFail();
            $this->assertSame(['94800.00', CompensationReason::Promotion], [$e2->base_salary, $e2->reason]);
            $this->assertSame($this->g6->id, $this->e2->fresh()?->grade_id);
            $this->assertTrue($this->cycle->fresh()?->isClosed());
        });
    }

    public function test_close_is_refused_when_a_salary_changed_since_launch()
    {
        $this->save($this->managerUser, $this->e1, ['merit_percent' => '3']);
        $this->actingAs($this->managerUser)->post(route('worksheet.submit', $this->cycle), ['view' => 'team', 'ids' => [$this->row($this->e1)->id]]);
        foreach ([$this->approverUser, $this->financeUser, $this->hr] as $user) {
            $this->actingAs($user)->post(route('worksheet.approve', $this->cycle), ['view' => 'approvals']);
        }
        $this->as(fn () => EmployeeCompensation::query()->where('employee_id', $this->e1->id)->update(['base_salary' => '101000']));

        $this->actingAs($this->hr)->post(route('cycles.close', $this->cycle))->assertSessionHasErrors('close.0');
        $this->assertTrue($this->cycle->fresh()?->isOpen());
    }

    public function test_the_worksheet_round_trips_through_excel()
    {
        $response = $this->actingAs($this->managerUser)->get(route('worksheet.export', [$this->cycle, 'view' => 'team']))->assertOk();
        $downloaded = $response->getFile()->getPathname();
        $rows = SimpleExcelReader::create($downloaded, 'xlsx')->getRows()->all();
        $this->assertCount(2, $rows);

        $write = function (callable $change) use ($rows): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'wst').'.xlsx';
            $writer = SimpleExcelWriter::create($path);
            foreach ($rows as $row) {
                $writer->addRow($change($row));
            }
            $writer->close();

            return new UploadedFile($path, 'worksheet.xlsx', null, null, true);
        };
        $e1Code = $this->e1->employee_code;

        // A bad grade on one row: nothing is saved.
        $bad = $write(fn ($r) => $r['Employee ID'] === $e1Code ? [...$r, 'Merit %' => '3'] : [...$r, 'New grade' => 'G99']);
        $this->actingAs($this->managerUser)->post(route('worksheet.upload', $this->cycle), ['file' => $bad])->assertSessionHasErrors('upload.0');
        $this->assertNull($this->row($this->e1)->merit_percent);

        // Merit % for E1, merit amount for E2 (5,000 of 80,000 = 6.25%).
        $good = $write(fn ($r) => $r['Employee ID'] === $e1Code ? [...$r, 'Merit %' => '3'] : [...$r, 'Merit amount' => '5000', 'Comment' => 'Strong year']);
        $this->actingAs($this->managerUser)->post(route('worksheet.upload', $this->cycle), ['file' => $good])->assertSessionHasNoErrors();

        $this->assertSame('103000.00', $this->row($this->e1)->new_salary);
        $e2 = $this->row($this->e2);
        $this->assertSame(['6.250', '85000.00', 'Strong year'], [$e2->merit_percent, $e2->new_salary, $e2->comment]);
    }
}
