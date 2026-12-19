<?php

namespace App\Http\Controllers;

use App\Domain\Organization\Models\BusinessUnit;
use App\Domain\Organization\Models\CostCenter;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Division;
use App\Domain\Organization\Models\Grade;
use App\Domain\Organization\Models\JobFamily;
use App\Domain\Organization\Models\JobLevel;
use App\Domain\Organization\Models\Location;
use Illuminate\Database\Eloquent\Model;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only lists of organization reference data (most of it comes from imports).
 */
class OrganizationController extends Controller
{
    public function index(): Response
    {
        $list = fn ($query, array $extra = []) => $query->withCount('employees')->get()
            ->map(fn (Model $m) => ['id' => $m->getKey(), 'name' => $m->getAttribute('name'), 'employees_count' => $m->getAttribute('employees_count'), ...array_map(fn ($k) => $m->getAttribute($k), array_combine($extra, $extra))])
            ->values();

        return Inertia::render('organization/Index', [
            'departments' => $list(Department::query()->orderBy('name')),
            'locations' => $list(Location::query()->orderBy('name'), ['country_code', 'currency']),
            'jobFamilies' => $list(JobFamily::query()->orderBy('name')),
            'jobLevels' => $list(JobLevel::query()->orderBy('rank'), ['code', 'rank']),
            'grades' => $list(Grade::query()->orderBy('rank'), ['code', 'rank']),
            'businessUnits' => $list(BusinessUnit::query()->orderBy('name')),
            'divisions' => $list(Division::query()->orderBy('name')),
            'costCenters' => $list(CostCenter::query()->orderBy('name')),
        ]);
    }
}
