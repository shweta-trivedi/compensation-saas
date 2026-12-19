<?php

namespace App\Http\Controllers;

use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\JobFamily;
use App\Domain\Organization\Models\JobLevel;
use App\Domain\Organization\Models\Location;
use Illuminate\Database\Eloquent\Model;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only lists of departments, locations, job families and levels (most come from imports).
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
        ]);
    }
}
