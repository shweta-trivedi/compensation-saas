<?php

namespace App\Http\Controllers;

use App\Domain\Compensation\BandPosition;
use App\Domain\Compensation\CareerLadder;
use App\Domain\Compensation\PayStructure;
use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Employees\Models\EmployeePayComponent;
use App\Domain\Employees\Models\EmployeeRating;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Location;
use App\Domain\Tenancy\Countries;
use App\Domain\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $department = (int) $request->query('department', 0);
        $location = (int) $request->query('location', 0);
        $canSeeSalary = (bool) $request->user()?->can('salaries.view');

        $structure = $canSeeSalary ? $this->payStructure() : null;

        $employees = Employee::query()
            ->with(['department:id,name', 'location:id,name,country_code', 'jobLevel:id,code', 'manager:id,first_name,last_name'])
            ->when($canSeeSalary, fn (Builder $q) => $q->with(['currentCompensation', 'grade:id,code']))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
                $q->where(fn (Builder $q) => $q
                    ->whereRaw('lower(employee_code) like ?', [$like])
                    ->orWhereRaw("lower(first_name || ' ' || last_name) like ?", [$like])
                    ->orWhereRaw('lower(email) like ?', [$like])
                    ->orWhereRaw('lower(job_title) like ?', [$like]));
            })
            ->when(EmployeeStatus::tryFrom($status) !== null, fn (Builder $q) => $q->where('status', $status))
            ->when($department > 0, fn (Builder $q) => $q->where('department_id', $department))
            ->when($location > 0, fn (Builder $q) => $q->where('location_id', $location))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Employee $e) => [
                'id' => $e->id,
                'employee_code' => $e->employee_code,
                'name' => $e->full_name,
                'email' => $e->email,
                'job_title' => $e->job_title,
                'department' => $e->department?->name,
                'location' => $e->location?->name,
                'job_level' => $e->jobLevel?->code,
                'manager' => $e->manager?->full_name,
                'status' => $e->status->value,
                'salary' => $canSeeSalary && $e->currentCompensation ? $this->money($e->currentCompensation) : null,
                'band' => $structure ? $this->bandSummary($structure->positionOf($e)) : null,
            ]);

        return Inertia::render('employees/Index', [
            'employees' => $employees,
            'filters' => ['search' => $search, 'status' => $status, 'department' => $department ?: '', 'location' => $location ?: ''],
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'locations' => Location::query()->orderBy('name')->get(['id', 'name']),
            'total' => Employee::query()->count(),
            'canSeeSalary' => $canSeeSalary,
            'canImport' => (bool) $request->user()?->can('employees.import'),
        ]);
    }

    public function show(Request $request, Employee $employee): Response
    {
        $user = $request->user();
        $canSeeSalary = (bool) $user?->can('salaries.view');
        $canSeeSensitive = (bool) $user?->can('employees.view-sensitive');

        $employee->load([
            'department', 'location', 'jobFamily', 'jobLevel', 'grade', 'businessUnit', 'division', 'costCenter',
            'manager', 'approver1', 'approver2', 'approver3', 'ratings', 'currentCompensation', 'currentPayComponents',
            'directReports' => fn ($q) => $q->orderBy('last_name'),
        ]);

        $until = $employee->termination_date ?? CarbonImmutable::today();
        $years = fn (?CarbonImmutable $from) => $from === null ? null : round($from->diffInMonths($until) / 12, 1);
        $person = fn (?Employee $e) => $e === null ? null : ['id' => $e->id, 'name' => $e->full_name];

        $structure = $canSeeSalary ? $this->payStructure() : null;
        $current = $employee->currentCompensation;

        return Inertia::render('employees/Show', [
            'employee' => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->full_name,
                'email' => $employee->email,
                'gender' => $canSeeSensitive ? $employee->gender?->label() : null,
                'job_title' => $employee->job_title,
                'employee_role' => $employee->employee_role,
                'job_family' => $employee->jobFamily?->name,
                'sub_function' => $employee->sub_function,
                'job_level' => $employee->jobLevel ? $this->codeName($employee->jobLevel->code, $employee->jobLevel->name) : null,
                'grade' => $employee->grade ? $this->codeName($employee->grade->code, $employee->grade->name) : null,
                'employee_group' => $employee->employee_group,
                'employment_type' => $employee->employment_type->label(),
                'status' => $employee->status->value,
                'business_unit' => $employee->businessUnit?->name,
                'division' => $employee->division?->name,
                'department' => $employee->department?->name,
                'cost_center' => $employee->costCenter?->name,
                'location' => $employee->location?->name,
                'city' => $employee->city,
                'country' => $employee->country_code ? (Countries::all()[$employee->country_code]['name'] ?? $employee->country_code) : null,
                'hire_date' => $employee->hire_date->toDateString(),
                'role_start_date' => $employee->role_start_date?->toDateString(),
                'termination_date' => $employee->termination_date?->toDateString(),
                'tenure_years' => $years($employee->hire_date),
                'tenure_in_role_years' => $years($employee->role_start_date),
                'manager' => $person($employee->manager),
                'approvers' => array_values(array_filter([$person($employee->approver1), $person($employee->approver2), $person($employee->approver3)])),
                'direct_reports' => $employee->directReports->map(fn (Employee $r) => ['id' => $r->id, 'name' => $r->full_name, 'job_title' => $r->job_title])->values(),
                'ratings' => $employee->ratings->map(fn (EmployeeRating $r) => ['period' => $r->period, 'rating' => $r->rating])->values(),
                'custom_fields' => (object) $employee->custom_fields,
                'source' => $employee->source->value,
            ],
            'pay' => $canSeeSalary ? $this->currentPay($employee) : null,
            'bandPosition' => $structure?->positionOf($employee)->toArray(),
            'ladder' => $structure === null ? null : (new CareerLadder($structure))->for(
                $employee,
                $current->currency ?? $structure->converter()->companyCurrency(),
                $current !== null ? (string) $current->base_salary : null,
                showPeople: true,
            ),
            'compensations' => $canSeeSalary
                ? $employee->compensations()->get()->map(fn (EmployeeCompensation $c) => [
                    'id' => $c->id,
                    'effective_from' => $c->effective_from->toDateString(),
                    'effective_to' => $c->effective_to?->toDateString(),
                    'salary' => $this->money($c),
                    'variable_target_percent' => $c->variable_target_percent,
                    'reason' => $c->reason->label(),
                    'import_batch_id' => $c->import_batch_id,
                ])
                : null,
            'allowances' => $canSeeSalary
                ? $employee->payComponents()->get()->map(fn (EmployeePayComponent $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'amount' => (string) BigDecimal::of($c->amount)->toScale(2),
                    'currency' => $c->currency,
                    'effective_from' => $c->effective_from->toDateString(),
                    'effective_to' => $c->effective_to?->toDateString(),
                ])
                : null,
        ]);
    }

    /**
     * Current pay package: base, variable target and allowances, with total fixed pay
     * (base + allowances in the same currency).
     *
     * @return array<string, mixed>|null
     */
    private function currentPay(Employee $employee): ?array
    {
        $comp = $employee->currentCompensation;
        if ($comp === null && $employee->currentPayComponents->isEmpty()) {
            return null;
        }

        $currency = $comp->currency ?? $employee->currentPayComponents->first()?->currency;
        $total = BigDecimal::of($comp->base_salary ?? '0');
        foreach ($employee->currentPayComponents as $c) {
            if ($c->currency === $currency) {
                $total = $total->plus($c->amount);
            }
        }

        return [
            'base' => $comp ? (string) BigDecimal::of($comp->base_salary)->toScale(2) : null,
            'currency' => $currency,
            'variable_target_percent' => $comp?->variable_target_percent,
            'allowances' => $employee->currentPayComponents->map(fn (EmployeePayComponent $c) => [
                'name' => $c->name, 'amount' => (string) BigDecimal::of($c->amount)->toScale(2), 'currency' => $c->currency,
            ])->values(),
            'total_fixed' => (string) $total->toScale(2),
        ];
    }

    private function payStructure(): PayStructure
    {
        $tenant = app(TenantContext::class)->get();
        abort_if($tenant === null, 403);

        return PayStructure::forCompany($tenant->default_currency);
    }

    /**
     * @return array{compa_ratio: string|null, position: string|null, label: string, reason: string|null}
     */
    private function bandSummary(BandPosition $p): array
    {
        return ['compa_ratio' => $p->compaRatio, 'position' => $p->position, 'label' => $p->label(), 'reason' => $p->reason];
    }

    private function codeName(string $code, string $name): string
    {
        return $code === $name ? $code : $code.' · '.$name;
    }

    /**
     * @return array{amount: string, currency: string}
     */
    private function money(EmployeeCompensation $c): array
    {
        return ['amount' => (string) BigDecimal::of($c->base_salary)->toScale(2), 'currency' => $c->currency];
    }
}
