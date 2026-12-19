<?php

namespace App\Http\Controllers;

use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Location;
use Brick\Math\BigDecimal;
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

        $employees = Employee::query()
            ->with(['department:id,name', 'location:id,name', 'jobLevel:id,code', 'manager:id,first_name,last_name'])
            ->when($canSeeSalary, fn (Builder $q) => $q->with('currentCompensation'))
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
        $canSeeSalary = (bool) $request->user()?->can('salaries.view');
        $employee->load(['department', 'location', 'jobFamily', 'jobLevel', 'manager', 'directReports' => fn ($q) => $q->orderBy('last_name')]);

        return Inertia::render('employees/Show', [
            'employee' => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->full_name,
                'email' => $employee->email,
                'job_title' => $employee->job_title,
                'department' => $employee->department?->name,
                'location' => $employee->location?->name,
                'job_family' => $employee->jobFamily?->name,
                'job_level' => $employee->jobLevel ? $employee->jobLevel->code.' · '.$employee->jobLevel->name : null,
                'manager' => $employee->manager ? ['id' => $employee->manager->id, 'name' => $employee->manager->full_name] : null,
                'direct_reports' => $employee->directReports->map(fn (Employee $r) => ['id' => $r->id, 'name' => $r->full_name, 'job_title' => $r->job_title])->values(),
                'employment_type' => $employee->employment_type->label(),
                'status' => $employee->status->value,
                'hire_date' => $employee->hire_date->toDateString(),
                'termination_date' => $employee->termination_date?->toDateString(),
                'source' => $employee->source->value,
            ],
            'compensations' => $canSeeSalary
                ? $employee->compensations()->get()->map(fn (EmployeeCompensation $c) => [
                    'id' => $c->id,
                    'effective_from' => $c->effective_from->toDateString(),
                    'effective_to' => $c->effective_to?->toDateString(),
                    'salary' => $this->money($c),
                    'reason' => $c->reason->label(),
                    'import_batch_id' => $c->import_batch_id,
                ])
                : null,
        ]);
    }

    /**
     * @return array{amount: string, currency: string}
     */
    private function money(EmployeeCompensation $c): array
    {
        return ['amount' => (string) BigDecimal::of($c->base_salary)->toScale(2), 'currency' => $c->currency];
    }
}
