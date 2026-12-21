<?php

namespace App\Http\Controllers\Compensation;

use App\Domain\Compensation\Models\SalaryBand;
use App\Domain\Compensation\SalaryBandImporter;
use App\Domain\Compensation\SaveSalaryBand;
use App\Domain\Employees\Models\Employee;
use App\Domain\Imports\Files\SpreadsheetFile;
use App\Domain\Imports\Parsing\DateParser;
use App\Domain\Organization\Models\Grade;
use App\Domain\Organization\Models\JobFamily;
use App\Domain\Tenancy\Countries;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Compensation → Salary bands: pay ranges per grade × country (× job family), versioned by date.
 */
class SalaryBandController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(Request $request): Response
    {
        $country = strtoupper((string) $request->query('country', ''));
        $gradeId = (int) $request->query('grade', 0);
        $show = (string) $request->query('show', 'current'); // current | all
        $today = CarbonImmutable::today();

        $bands = SalaryBand::query()
            ->with(['grade:id,code,name,rank', 'jobFamily:id,name'])
            ->when($country !== '', fn ($q) => $q->where('country_code', $country))
            ->when($gradeId > 0, fn ($q) => $q->where('grade_id', $gradeId))
            ->when($show !== 'all', fn ($q) => $q->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today->toDateString())))
            ->join('grades', 'grades.id', '=', 'salary_bands.grade_id')
            ->orderBy('salary_bands.country_code')
            ->orderBy('grades.rank')
            ->orderBy('salary_bands.job_family_id')
            ->orderByDesc('salary_bands.effective_from')
            ->select('salary_bands.*')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (SalaryBand $b) => [
                'id' => $b->id,
                'grade_id' => $b->grade_id,
                'grade' => $b->grade->code,
                'country_code' => $b->country_code,
                'job_family_id' => $b->job_family_id,
                'job_family' => $b->jobFamily?->name,
                'currency' => $b->currency,
                'min_salary' => $b->min_salary,
                'mid_salary' => $b->mid_salary,
                'max_salary' => $b->max_salary,
                'spread' => (string) BigDecimal::of($b->max_salary)->minus($b->min_salary)->multipliedBy(100)->dividedBy($b->min_salary, 0, RoundingMode::HalfUp),
                'effective_from' => $b->effective_from->toDateString(),
                'effective_to' => $b->effective_to?->toDateString(),
                'state' => match (true) {
                    $b->effective_from->isAfter($today) => 'future',
                    $b->effective_to !== null && $b->effective_to->isBefore($today) => 'expired',
                    default => 'current',
                },
            ]);

        // Countries used by employees first, then every known country.
        $used = Employee::query()->whereNotNull('country_code')->distinct()->pluck('country_code')->all();
        $countries = collect(Countries::all())->map(fn ($c, $code) => ['value' => $code, 'label' => "{$c['name']} ({$code})"]);
        foreach ($used as $code) {
            if (! $countries->has($code)) {
                $countries->put($code, ['value' => $code, 'label' => $code]);
            }
        }

        return Inertia::render('compensation/Bands', [
            'bands' => $bands,
            'filters' => ['country' => $country, 'grade' => $gradeId ?: '', 'show' => $show],
            'grades' => Grade::query()->orderBy('rank')->get(['id', 'code', 'name']),
            'jobFamilies' => JobFamily::query()->orderBy('name')->get(['id', 'name']),
            'countries' => $countries->sortBy(fn ($c) => in_array($c['value'], $used, true) ? '0'.$c['label'] : '1'.$c['label'])->values(),
            'defaultCurrency' => $this->tenant()->default_currency,
            'countryCurrencies' => collect(Countries::all())->map(fn ($c) => $c['currency']),
            'canManage' => (bool) $request->user()?->can('bands.manage'),
        ]);
    }

    public function store(Request $request, SaveSalaryBand $saver): RedirectResponse
    {
        $data = $this->validated($request, withKey: true);
        $saver->create([
            'grade_id' => (int) $data['grade_id'],
            'country_code' => (string) $data['country_code'],
            'job_family_id' => empty($data['job_family_id']) ? null : (int) $data['job_family_id'],
            'currency' => (string) $data['currency'],
            'min_salary' => (string) $data['min_salary'],
            'mid_salary' => (string) $data['mid_salary'],
            'max_salary' => (string) $data['max_salary'],
            'effective_from' => (string) $data['effective_from'],
            'created_by' => $request->user()?->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Band saved.']);

        return back();
    }

    /**
     * Change the amounts or currency of one version. To change the dates, add a new version.
     */
    public function update(Request $request, SalaryBand $band): RedirectResponse
    {
        $data = $this->validated($request, withKey: false);
        SaveSalaryBand::checkAmounts($data['min_salary'], $data['mid_salary'], $data['max_salary']);
        $band->update([...$data, 'currency' => strtoupper($data['currency'])]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Band updated.']);

        return back();
    }

    public function destroy(SalaryBand $band): RedirectResponse
    {
        $band->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Band version deleted.']);

        return back();
    }

    public function upload(Request $request, SalaryBandImporter $importer): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx']], [
            'file.mimes' => 'Please upload a CSV or Excel (.xlsx) file.',
        ]);

        $file = $request->file('file');
        abort_if($file === null || is_array($file), 422);

        $type = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $path = (string) $file->getRealPath();
        if ($type === 'csv') {
            SpreadsheetFile::normalizeCsvEncoding($path);
        }

        $order = $this->tenant()->country_code === 'US' ? DateParser::MDY : DateParser::DMY;
        $result = $importer->import($path, $type, $order, $request->user()?->id);

        if ($result['errors'] !== []) {
            $messages = [];
            foreach (array_slice($result['errors'], 0, 100) as $i => $message) {
                $messages["upload.{$i}"] = $message;
            }

            throw ValidationException::withMessages($messages);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$result['saved']} bands saved."]);

        return back();
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Grade', 'Country', 'Job Family', 'Currency', 'Min', 'Mid', 'Max', 'Effective From'], escape: '');
            fputcsv($out, ['G5', 'IN', '', 'INR', '1500000', '1900000', '2300000', '2026-04-01'], escape: '');
            fputcsv($out, ['G5', 'IN', 'Engineering', 'INR', '1700000', '2100000', '2500000', '2026-04-01'], escape: '');
            fputcsv($out, ['G5', 'US', '', 'USD', '95000', '115000', '135000', '2026-04-01'], escape: '');
            fclose($out);
        }, 'salary-bands-template.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $withKey): array
    {
        $rules = [
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'min_salary' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'mid_salary' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'max_salary' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
        ];

        if ($withKey) {
            $rules += [
                'grade_id' => ['required', 'integer', Rule::exists('grades', 'id')->where('tenant_id', $this->tenant()->id)],
                'country_code' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'],
                'job_family_id' => ['nullable', 'integer', Rule::exists('job_families', 'id')->where('tenant_id', $this->tenant()->id)],
                'effective_from' => ['required', 'date_format:Y-m-d'],
            ];
        }

        $data = $request->validate($rules);
        foreach (['min_salary', 'mid_salary', 'max_salary'] as $f) {
            $data[$f] = (string) BigDecimal::of((string) $data[$f])->toScale(2, RoundingMode::HalfUp);
        }

        return $data;
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->get();
        abort_if($tenant === null, 403);

        return $tenant;
    }
}
