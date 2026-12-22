<?php

namespace App\Console\Commands;

use App\Domain\Compensation\Cycles\CycleStatus;
use App\Domain\Compensation\Cycles\MeritGrid;
use App\Domain\Compensation\Cycles\ParticipantSync;
use App\Domain\Compensation\Cycles\RatingScale;
use App\Domain\Compensation\Models\ExchangeRate;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Compensation\Models\SalaryBand;
use App\Domain\Compensation\SalaryBandImporter;
use App\Domain\Imports\Employees\EmployeeFields;
use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Jobs\CommitEmployeeImport;
use App\Domain\Imports\Jobs\ValidateEmployeeImport;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Parsing\DateParser;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * Local demo only: fills a company with the sample employees, salary bands, exchange rates,
 * a rating scale and a launched review cycle, so the worksheet can be tried straight away.
 * Safe to run again: existing bands, rates, ratings and the demo cycle are kept.
 */
class DemoData extends Command
{
    protected $signature = 'app:demo-data {tenant=1 : Company id} {--force : Allow outside the local environment}';

    protected $description = 'Load sample employees, bands, ratings and a launched review cycle into a company (local demo)';

    private const CYCLE_NAME = 'Demo review 2027';

    public function handle(TenantContext $context, SalaryBandImporter $bands, ParticipantSync $sync): int
    {
        if (! app()->environment('local') && ! $this->option('force')) {
            $this->error('This loads demo data. Run it only on a local copy (or pass --force).');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->find((int) $this->argument('tenant'));
        if ($tenant === null) {
            $this->error('No company with that id.');

            return self::FAILURE;
        }

        return $context->runAs($tenant, function () use ($tenant, $context, $bands, $sync): int {
            $this->info("Company: {$tenant->name} ({$tenant->default_currency})");

            $this->importEmployees($tenant, $context);

            if (SalaryBand::query()->doesntExist()) {
                $result = $bands->import(resource_path('samples/salary-bands-sample.csv'), 'csv', DateParser::DMY, null);
                $this->line($result['errors'] === [] ? "  Salary bands: {$result['saved']} added" : '  Salary bands: '.implode(' ', $result['errors']));
            } else {
                $this->line('  Salary bands: already there, kept');
            }

            $rates = ['INR' => '1', 'USD' => '85.50', 'GBP' => '107.25', 'SGD' => '63.50', 'EUR' => '92.00'];
            $base = $rates[$tenant->default_currency] ?? null;
            if ($base !== null) {
                foreach ($rates as $currency => $inInr) {
                    if ($currency === $tenant->default_currency) {
                        continue;
                    }
                    // Rates are "1 unit = X company currency"; the table above is against INR.
                    $rate = bcdiv($inInr, $base, 8);
                    ExchangeRate::query()->firstOrCreate(['currency' => $currency, 'effective_from' => '2026-01-01'], ['rate' => $rate]);
                }
                $this->line('  Exchange rates: ready');
            }

            $this->ratingScale();

            $this->cycle($tenant, $sync);

            $this->scenarios();

            $this->users($tenant);

            $this->newLine();
            $this->info('Done. Log in as the manager rohan.gupta@acme-demo.com to plan increases.');

            return self::SUCCESS;
        });
    }

    /** One login per role, all with this password. Managers match employees by email. */
    public const PASSWORD = 'Test@12345';

    /** @var list<array{string, string, string}> */
    public const USERS = [
        ['Company Admin (test)', 'admin@acme-demo.com', Roles::ORG_ADMIN],
        ['HR Admin (test)', 'hr@acme-demo.com', Roles::HR_ADMIN],
        ['Compensation Manager (test)', 'comp@acme-demo.com', Roles::COMP_MANAGER],
        ['Rohan Gupta', 'rohan.gupta@acme-demo.com', Roles::DEPT_MANAGER],
        ['James Whitaker', 'james.whitaker@acme-demo.com', Roles::DEPT_MANAGER],
        ['Kavya Reddy', 'kavya.reddy@acme-demo.com', Roles::DEPT_MANAGER],
        ['Finance Approver (test)', 'finance@acme-demo.com', Roles::FINANCE_APPROVER],
        ['Executive Viewer (test)', 'exec@acme-demo.com', Roles::EXEC_VIEWER],
    ];

    /**
     * Create or reset the test logins. A login that belongs to another company is left alone.
     */
    private function users(Tenant $tenant): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($tenant->id);

        $made = [];
        foreach (self::USERS as [$name, $email, $role]) {
            $user = User::query()->where('email', $email)->first();
            if ($user !== null && $user->tenant_id !== $tenant->id) {
                $this->warn("  {$email} belongs to another company, skipped");

                continue;
            }
            $user ??= new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'tenant_id' => $tenant->id,
                'password' => Hash::make(self::PASSWORD),
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
            $user->syncRoles([$role]);
            $made[] = $email;
        }

        $registrar->forgetCachedPermissions();
        $this->line('  Test logins (password '.self::PASSWORD.'): '.implode(', ', $made));
    }

    /**
     * Make sure the sample's four ratings are on the scale, best first. An existing entry that
     * already matches one of them (by label or alias) is reused and gets the missing spellings;
     * other existing entries are kept and moved after the four.
     */
    private function ratingScale(): void
    {
        $demo = [
            ['Outstanding', []],
            ['Exceeds Expectations', ['Exceeds']],
            ['Meets Expectations', ['Meets']],
            ['Partially Meets', ['Below Expectations']],
        ];

        $kept = [];
        foreach ($demo as $i => [$label, $aliases]) {
            $scale = new RatingScale;
            $rating = $scale->match($label);
            foreach ($aliases as $alias) {
                $rating ??= $scale->match($alias);
            }

            if ($rating === null) {
                $rating = PerformanceRating::create(['label' => $label, 'sort_order' => 100 + $i, 'aliases' => []]);
                $scale = new RatingScale;
            }

            $spellings = $rating->aliases;
            foreach ([$label, ...$aliases] as $text) {
                if ($scale->match($text) === null && RatingScale::normalise($text) !== RatingScale::normalise($rating->label)) {
                    $spellings[] = $text;
                }
            }
            $rating->update(['aliases' => array_values(array_unique($spellings))]);
            $kept[] = $rating->id;
        }

        $order = 1;
        foreach ($kept as $id) {
            PerformanceRating::query()->whereKey($id)->update(['sort_order' => $order++]);
        }
        foreach (PerformanceRating::query()->whereNotIn('id', $kept)->orderBy('sort_order')->get() as $other) {
            $other->update(['sort_order' => $order++]);
        }

        $this->line('  Rating scale: '.PerformanceRating::query()->orderBy('sort_order')->pluck('label')->implode(', '));
    }

    private function importEmployees(Tenant $tenant, TenantContext $context): void
    {
        $path = 'imports/demo-'.uniqid().'.csv';
        Storage::disk('local')->put($path, (string) file_get_contents(resource_path('samples/employees-sample.csv')));
        $headers = str_getcsv((string) strtok((string) file_get_contents(resource_path('samples/employees-sample.csv')), "\n"));

        $batch = ImportBatch::create([
            'type' => ImportBatch::TYPE_EMPLOYEES,
            'source' => 'csv',
            'status' => ImportStatus::Uploaded,
            'original_filename' => 'employees-sample.csv',
            'file_path' => $path,
            'headers' => $headers,
            'mapping' => EmployeeFields::autoMap($headers),
            'options' => [
                'date_order' => DateParser::DMY,
                'auto_create' => true,
                'salary_effective_date' => now()->toDateString(),
                'rating_period' => (string) now()->year,
                'extras' => ['Transport Allowance' => 'allowance', 'Highest Qualification' => 'custom'],
            ],
        ]);

        (new ValidateEmployeeImport($batch->id, $tenant->id))->handle($context);
        $batch->refresh()->update(['status' => ImportStatus::Committing]);
        (new CommitEmployeeImport($batch->id, $tenant->id))->handle($context);
        $batch->refresh();

        $this->line("  Employees: sample imported ({$batch->status->value})");
    }

    /**
     * Three starter budget scenarios on the demo cycle, if it has none.
     */
    private function scenarios(): void
    {
        $cycle = ReviewCycle::query()->where('name', self::CYCLE_NAME)->first();
        if ($cycle === null || $cycle->scenarios()->exists()) {
            return;
        }

        foreach ([
            ['5% for everyone', ['merit_mode' => 'flat', 'merit_percent' => '5', 'promotion_mode' => 'none']],
            ['7% for everyone', ['merit_mode' => 'flat', 'merit_percent' => '7', 'promotion_mode' => 'none']],
            ['10% + 10% promoted', ['merit_mode' => 'flat', 'merit_percent' => '10', 'promotion_mode' => 'model', 'promotion_rate' => '10', 'promotion_increase' => '12']],
        ] as [$name, $settings]) {
            $cycle->scenarios()->create(['name' => $name, 'settings' => $settings]);
        }
        $this->line('  Budget scenarios: 5%, 7% and 10% + promotions added');
    }

    private function cycle(Tenant $tenant, ParticipantSync $sync): void
    {
        $cycle = ReviewCycle::query()->where('name', self::CYCLE_NAME)->first();
        if ($cycle !== null) {
            $this->line("  Review cycle: “{$cycle->name}” already exists ({$cycle->status->value}), kept");

            return;
        }

        $cycle = ReviewCycle::create([
            'name' => self::CYCLE_NAME,
            'currency' => $tenant->default_currency,
            'effective_date' => '2027-04-01',
            'rating_period' => (string) now()->year,
            'eligibility_cutoff' => '2027-01-01',
            'merit_budget_percent' => '4',
            'promotion_budget_percent' => '1',
            'lump_sum_above_max' => true,
            'finance_approval' => true,
            'filters' => [],
        ]);

        // Guideline % by rating (best first) × position: below, Q1, Q2, Q3, Q4, above.
        $grid = [
            [10, 9, 8, 7, 6, 3],
            [8, 7, 6, 5, 4, 2],
            [6, 5, 4, 3, 2, 0],
            [2, 1, 1, 0, 0, 0],
        ];
        foreach (PerformanceRating::query()->orderBy('sort_order')->get() as $row => $rating) {
            foreach (MeritGrid::POSITIONS as $col => $position) {
                $guideline = $grid[min($row, 3)][$col];
                MeritGridCell::create([
                    'review_cycle_id' => $cycle->id,
                    'performance_rating_id' => $rating->id,
                    'position' => $position,
                    'guideline_percent' => (string) $guideline,
                    'min_percent' => (string) max(0, $guideline - 1),
                    'max_percent' => (string) ($guideline + 1),
                ]);
            }
        }

        $result = $sync->sync($cycle);
        $cycle->update(['status' => CycleStatus::Open, 'launched_at' => now()]);
        $this->line("  Review cycle: “{$cycle->name}” launched with {$result['eligible']} eligible employees");
    }
}
