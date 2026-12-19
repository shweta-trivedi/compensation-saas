<?php

namespace App\Http\Controllers;

use App\Domain\Imports\Employees\EmployeeFields;
use App\Domain\Imports\Employees\EmployeeImportStore;
use App\Domain\Imports\Files\SpreadsheetFile;
use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Jobs\CommitEmployeeImport;
use App\Domain\Imports\Jobs\ValidateEmployeeImport;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportMapping;
use App\Domain\Imports\Models\ImportRow;
use App\Domain\Imports\Parsing\DateParser;
use App\Domain\Imports\RowAction;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Employee import wizard: upload → map columns → preview → import → result.
 * Reading, checking and saving run as background jobs; the page polls for progress.
 */
class ImportController extends Controller
{
    private const MAPPING_NAME = 'last-used';

    public function __construct(private readonly TenantContext $context) {}

    public function index(): Response
    {
        $batches = ImportBatch::query()
            ->with('creator:id,name')
            ->latest()
            ->paginate(20)
            ->through(fn (ImportBatch $b) => $this->batchSummary($b));

        return Inertia::render('imports/Index', ['batches' => $batches]);
    }

    public function create(): Response
    {
        return Inertia::render('imports/Create', [
            'fields' => $this->fieldList(),
            'maxRows' => SpreadsheetFile::MAX_ROWS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx'],
        ], [
            'file.mimes' => 'Please upload a CSV or Excel (.xlsx) file.',
            'file.max' => 'The file must be smaller than 10 MB.',
        ]);

        $tenant = $this->tenant();
        $upload = $request->file('file');
        abort_if($upload === null || is_array($upload), 422);

        $source = strtolower($upload->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $path = $upload->storeAs("imports/{$tenant->id}", Str::uuid().'.'.$source, 'local');
        abort_if($path === false, 500, 'The file could not be stored.');

        $absolute = Storage::disk('local')->path($path);

        try {
            if ($source === 'csv') {
                SpreadsheetFile::normalizeCsvEncoding($absolute);
            }
            $headers = (new SpreadsheetFile($absolute, $source))->headers();
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw ValidationException::withMessages([
                'file' => $e instanceof RuntimeException ? $e->getMessage() : 'This file could not be read. Is it a valid CSV or Excel file?',
            ]);
        }

        $batch = ImportBatch::create([
            'type' => ImportBatch::TYPE_EMPLOYEES,
            'source' => $source,
            'status' => ImportStatus::Uploaded,
            'original_filename' => Str::limit($upload->getClientOriginalName(), 250, ''),
            'file_path' => $path,
            'headers' => $headers,
            'mapping' => $mapping = $this->suggestMapping($headers),
            'options' => [
                'date_order' => $tenant->country_code === 'US' ? DateParser::MDY : DateParser::DMY,
                'auto_create' => true,
                'salary_effective_date' => now()->toDateString(),
                'rating_period' => (string) now()->year,
                'extras' => (object) EmployeeFields::suggestExtras($headers, $mapping),
            ],
            'created_by' => $request->user()?->id,
        ]);

        return to_route('imports.show', $batch);
    }

    public function show(Request $request, ImportBatch $import): Response
    {
        $filter = (string) $request->query('filter', 'all');
        $canSeeSensitive = (bool) $request->user()?->can('employees.view-sensitive');

        $rows = null;
        if (in_array($import->status, [ImportStatus::Validated, ImportStatus::Completed], true)) {
            $rows = ImportRow::query()
                ->where('import_batch_id', $import->id)
                ->when($filter === 'errors', fn ($q) => $q->where('action', RowAction::Skip))
                ->when($filter === 'warnings', fn ($q) => $q->whereRaw('jsonb_array_length(warnings) > 0'))
                ->when(in_array($filter, ['create', 'update', 'unchanged'], true), fn ($q) => $q->where('action', $filter))
                ->orderBy('row_number')
                ->paginate(50)
                ->withQueryString()
                ->through(fn (ImportRow $r) => [
                    'row_number' => $r->row_number,
                    'action' => $r->action?->value,
                    'employee_code' => $r->normalized['employee_code'] ?? null,
                    'name' => trim(($r->normalized['first_name'] ?? '').' '.($r->normalized['last_name'] ?? '')),
                    'errors' => $r->errors,
                    'warnings' => $r->warnings,
                    'changes' => $canSeeSensitive ? $r->changes : array_diff_key($r->changes, ['gender' => true]),
                    'employee_id' => $r->employee_id,
                ]);
        }

        $preview = $import->status === ImportStatus::Uploaded
            ? (new EmployeeImportStore)->file($import)->rows()->take(5)->values()->all()
            : [];

        return Inertia::render('imports/Show', [
            'batch' => [
                ...$this->batchSummary($import),
                'headers' => $import->headers,
                'mapping' => (object) $import->mapping,
                'options' => $import->options,
                'summary' => (object) $import->summary,
                'error_message' => $import->error_message,
            ],
            'fields' => $this->fieldList(),
            'dateOrders' => collect(DateParser::orders())->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'sampleRows' => $preview,
            'rows' => $rows,
            'filter' => $filter,
            'warningCount' => $import->status === ImportStatus::Uploaded ? 0
                : ImportRow::query()->where('import_batch_id', $import->id)->whereRaw('jsonb_array_length(warnings) > 0')->count(),
        ]);
    }

    /**
     * Save the column mapping and options, then check the file in the background.
     */
    public function updateMapping(Request $request, ImportBatch $import): RedirectResponse
    {
        abort_unless(in_array($import->status, [ImportStatus::Uploaded, ImportStatus::Validated, ImportStatus::Failed], true) && $import->committed_at === null, 409);

        $fields = EmployeeFields::keys();
        $data = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', Rule::in($import->headers)],
            'options.date_order' => ['required', Rule::in(array_keys(DateParser::orders()))],
            'options.auto_create' => ['required', 'boolean'],
            'options.salary_effective_date' => ['required', 'date_format:Y-m-d'],
            'options.rating_period' => ['nullable', 'string', 'max:20'],
            'options.extras' => ['nullable', 'array'],
            'options.extras.*.header' => ['required', 'string'],
            'options.extras.*.kind' => ['required', 'in:ignore,custom,allowance'],
        ]);

        $mapping = [];
        foreach ($fields as $field) {
            $mapping[$field] = $data['mapping'][$field] ?? null;
        }

        $missing = [];
        if ($mapping['employee_code'] === null) {
            $missing[] = 'Employee ID';
        }
        if ($mapping['hire_date'] === null) {
            $missing[] = 'Hire date';
        }
        if ($mapping['full_name'] === null && ($mapping['first_name'] === null || $mapping['last_name'] === null)) {
            $missing[] = 'First and last name (or Full name)';
        }
        if ($missing !== []) {
            throw ValidationException::withMessages(['mapping' => 'Please choose a column for: '.implode(', ', $missing).'.']);
        }

        $used = array_filter($mapping);
        if (count($used) !== count(array_unique($used))) {
            throw ValidationException::withMessages(['mapping' => 'Each column in your file can be used for only one field.']);
        }

        // Extra columns: only headers that exist and are not already matched to a field.
        $extras = [];
        foreach ((array) ($data['options']['extras'] ?? []) as $extra) {
            ['header' => $header, 'kind' => $kind] = $extra;
            if ($kind !== 'ignore' && in_array($header, $import->headers, true) && ! in_array($header, $used, true)) {
                $extras[$header] = $kind;
            }
        }

        $import->update([
            'mapping' => $mapping,
            'options' => [
                ...$data['options'],
                'rating_period' => trim((string) ($data['options']['rating_period'] ?? '')) ?: (string) now()->year,
                'extras' => (object) $extras,
            ],
            'status' => ImportStatus::Validating,
            'error_message' => null,
        ]);

        ImportMapping::query()->updateOrCreate(
            ['type' => ImportBatch::TYPE_EMPLOYEES, 'name' => self::MAPPING_NAME],
            ['mapping' => $mapping],
        );

        ValidateEmployeeImport::dispatch($import->id, $import->tenant_id);

        return to_route('imports.show', $import);
    }

    public function commit(ImportBatch $import): RedirectResponse
    {
        if ($import->status !== ImportStatus::Validated) {
            return back()->withErrors(['commit' => 'This import is not ready to be saved.']);
        }

        if ($import->created_count + $import->updated_count === 0) {
            return back()->withErrors(['commit' => 'There is nothing to import: every row is unchanged or has errors.']);
        }

        $import->update(['status' => ImportStatus::Committing]);
        CommitEmployeeImport::dispatch($import->id, $import->tenant_id);

        return to_route('imports.show', $import);
    }

    public function destroy(ImportBatch $import): RedirectResponse
    {
        abort_if($import->status->isProcessing() || $import->status === ImportStatus::Completed, 409);

        ImportRow::query()->where('import_batch_id', $import->id)->delete();
        Storage::disk('local')->delete($import->file_path);
        $import->update(['status' => ImportStatus::Cancelled]);

        return to_route('imports.index');
    }

    /**
     * The rows that could not be imported, with the original columns plus an "Errors" column,
     * so the user can fix them in Excel and upload just those again.
     */
    public function errors(ImportBatch $import): BinaryFileResponse
    {
        $tmp = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $writer = SimpleExcelWriter::create($tmp);

        ImportRow::query()
            ->where('import_batch_id', $import->id)
            ->where('action', RowAction::Skip)
            ->orderBy('row_number')
            ->lazy(500)
            ->each(function (ImportRow $row) use ($writer, $import): void {
                $line = ['Row' => $row->row_number];
                foreach ($import->headers as $header) {
                    $line[$header] = $row->raw[$header] ?? '';
                }
                $line['Errors'] = implode('; ', array_column($row->errors, 'message'));
                $writer->addRow($line);
            });

        $writer->close();

        return response()
            ->download($tmp, pathinfo($import->original_filename, PATHINFO_FILENAME).'-errors.xlsx')
            ->deleteFileAfterSend();
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Employee ID', 'First Name', 'Last Name', 'Email', 'Gender', 'Job Title', 'Employee Role', 'Job Family', 'Sub Function', 'Job Level', 'Grade', 'Employment Type', 'Employee Group', 'Status', 'Hire Date', 'Role Start Date', 'Termination Date', 'Business Unit', 'Division', 'Department', 'Cost Center', 'Location', 'City', 'Country', 'Manager ID', 'Approver 1', 'Approver 2', 'Base Salary', 'Currency', 'Variable Pay %', 'Transport Allowance', 'Performance Rating', 'Highest Qualification'], escape: '');
            fputcsv($out, ['E1001', 'Priya', 'Sharma', 'priya.sharma@example.com', 'Female', 'Software Engineer', 'Senior Associate', 'Engineering', 'Platform', 'L3', 'G5', 'Full-time', 'Regular', 'Active', '2023-04-01', '2024-04-01', '', 'Acme India', 'APAC', 'Engineering', 'CC-110', 'Bengaluru Office', 'Bengaluru', 'IN', 'E1000', 'E1000', 'E0900', '1800000', 'INR', '10', '24000', 'Exceeds Expectations', 'B.Tech'], escape: '');
            fclose($out);
        }, 'employee-import-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function sample(): BinaryFileResponse
    {
        return response()->download(resource_path('samples/employees-sample.csv'), 'employees-sample.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Use the mapping saved from the last import when it fits this file, otherwise guess from the headers.
     *
     * @param  list<string>  $headers
     * @return array<string, string|null>
     */
    private function suggestMapping(array $headers): array
    {
        $guess = EmployeeFields::autoMap($headers);

        $saved = ImportMapping::query()
            ->where('type', ImportBatch::TYPE_EMPLOYEES)
            ->where('name', self::MAPPING_NAME)
            ->value('mapping');

        if (! is_array($saved)) {
            return $guess;
        }

        foreach ($saved as $field => $header) {
            if (array_key_exists($field, $guess) && is_string($header) && in_array($header, $headers, true)) {
                $guess[$field] = $header;
            }
        }

        return $guess;
    }

    /**
     * @return list<array{key: string, section: string, label: string, required: bool, help: string}>
     */
    private function fieldList(): array
    {
        return array_values(collect(EmployeeFields::all())
            ->map(fn (array $f, string $key) => ['key' => $key, 'section' => $f['section'], 'label' => $f['label'], 'required' => $f['required'], 'help' => $f['help']])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function batchSummary(ImportBatch $b): array
    {
        return [
            'id' => $b->id,
            'original_filename' => $b->original_filename,
            'status' => $b->status->value,
            'status_label' => $b->status->label(),
            'processing' => $b->status->isProcessing(),
            'total_rows' => $b->total_rows,
            'error_rows' => $b->error_rows,
            'created_count' => $b->created_count,
            'updated_count' => $b->updated_count,
            'unchanged_count' => $b->unchanged_count,
            'created_by' => $b->creator?->name,
            'created_at' => $b->created_at?->toIso8601String(),
            'committed_at' => $b->committed_at?->toIso8601String(),
        ];
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->get();
        abort_if($tenant === null, 403);

        return $tenant;
    }
}
