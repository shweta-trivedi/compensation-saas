<?php

namespace App\Domain\Compensation;

use App\Domain\Imports\Employees\EmployeeFields;
use App\Domain\Imports\Files\SpreadsheetFile;
use App\Domain\Imports\Parsing\CountryParser;
use App\Domain\Imports\Parsing\DateParser;
use App\Domain\Imports\Parsing\InvalidValue;
use App\Domain\Imports\Parsing\MoneyParser;
use App\Domain\Organization\Models\Grade;
use App\Domain\Organization\Models\JobFamily;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Uploads salary bands from a CSV/XLSX file. Every row is checked first;
 * if any row has an error nothing is saved.
 *
 * Columns: Grade, Country, Job Family (optional), Currency, Min, Mid, Max, Effective From.
 */
final class SalaryBandImporter
{
    private const COLUMNS = [
        'grade' => ['grade', 'pay grade', 'band', 'grade code'],
        'country' => ['country', 'country code'],
        'job_family' => ['job family', 'function', 'family'],
        'currency' => ['currency', 'ccy'],
        'min' => ['min', 'minimum', 'min salary', 'range min', 'band min'],
        'mid' => ['mid', 'midpoint', 'mid point', 'median', 'mid salary', 'target'],
        'max' => ['max', 'maximum', 'max salary', 'range max', 'band max'],
        'effective_from' => ['effective from', 'effective date', 'from', 'start date'],
    ];

    public const MAX_ROWS = 5000;

    public function __construct(private readonly SaveSalaryBand $saver) {}

    /**
     * @return array{saved: int, errors: list<string>}
     */
    public function import(string $path, string $type, string $dateOrder, ?int $userId): array
    {
        $file = new SpreadsheetFile($path, $type);

        try {
            $headers = $file->headers();
        } catch (RuntimeException $e) {
            return ['saved' => 0, 'errors' => [$e->getMessage()]];
        }

        $map = [];
        foreach (self::COLUMNS as $field => $aliases) {
            foreach ($headers as $header) {
                if (in_array(EmployeeFields::normalizeHeader($header), array_map(EmployeeFields::normalizeHeader(...), $aliases), true)) {
                    $map[$field] = $header;
                    break;
                }
            }
        }

        $missing = array_diff(['grade', 'country', 'currency', 'min', 'mid', 'max', 'effective_from'], array_keys($map));
        if ($missing !== []) {
            return ['saved' => 0, 'errors' => ['Missing columns: '.implode(', ', $missing).'. Download the template to see the expected columns.']];
        }

        $grades = Grade::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtolower((string) $code) => (int) $id])->all();
        $families = JobFamily::query()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower((string) $name) => (int) $id])->all();

        $errors = [];
        $valid = [];
        $seen = [];

        foreach ($file->rows() as $line => $row) {
            if (count($valid) + count($errors) >= self::MAX_ROWS) {
                $errors[] = 'The file has more than '.self::MAX_ROWS.' rows.';
                break;
            }

            $get = fn (string $f) => isset($map[$f]) ? ($row[$map[$f]] ?? null) : null;

            try {
                $gradeCode = $get('grade') ?? throw new InvalidValue('Grade is missing');
                $gradeId = $grades[mb_strtolower($gradeCode)] ?? throw new InvalidValue("Grade \"{$gradeCode}\" does not exist (add it via an employee import first)");

                $familyId = null;
                if (($familyName = $get('job_family')) !== null) {
                    $familyId = $families[mb_strtolower($familyName)] ?? throw new InvalidValue("Job family \"{$familyName}\" does not exist");
                }

                $country = CountryParser::parse($get('country') ?? throw new InvalidValue('Country is missing'));
                $currency = strtoupper($get('currency') ?? throw new InvalidValue('Currency is missing'));
                if (! preg_match('/^[A-Z]{3}$/', $currency)) {
                    throw new InvalidValue("\"{$currency}\" is not a 3-letter currency code");
                }

                $amounts = [];
                foreach (['min', 'mid', 'max'] as $f) {
                    $amounts[$f] = MoneyParser::parse($get($f) ?? throw new InvalidValue(ucfirst($f).' is missing'));
                }
                $from = DateParser::parse($get('effective_from') ?? throw new InvalidValue('Effective from is missing'), $dateOrder)->toDateString();

                SaveSalaryBand::checkAmounts($amounts['min'], $amounts['mid'], $amounts['max']);

                $key = "{$gradeId}|{$country}|{$familyId}|{$from}";
                if (isset($seen[$key])) {
                    throw new InvalidValue("same band and date as row {$seen[$key]}");
                }
                $seen[$key] = $line;

                $valid[$line] = [
                    'grade_id' => $gradeId, 'country_code' => $country, 'job_family_id' => $familyId, 'currency' => $currency,
                    'min_salary' => $amounts['min'], 'mid_salary' => $amounts['mid'], 'max_salary' => $amounts['max'],
                    'effective_from' => $from, 'created_by' => $userId,
                ];
            } catch (InvalidValue $e) {
                $errors[] = "Row {$line}: ".$e->getMessage();
            } catch (ValidationException $e) {
                $errors[] = "Row {$line}: ".collect($e->errors())->flatten()->first();
            }
        }

        if ($errors !== []) {
            return ['saved' => 0, 'errors' => $errors];
        }
        if ($valid === []) {
            return ['saved' => 0, 'errors' => ['The file has no band rows.']];
        }

        // Oldest first, so later versions close earlier ones.
        uasort($valid, fn ($a, $b) => strcmp($a['effective_from'], $b['effective_from']));

        try {
            DB::transaction(function () use ($valid, &$errors): void {
                foreach ($valid as $line => $data) {
                    try {
                        $this->saver->create($data);
                    } catch (ValidationException $e) {
                        $errors[] = "Row {$line}: ".collect($e->errors())->flatten()->first();
                    }
                }
                if ($errors !== []) {
                    throw new RuntimeException('rollback');
                }
            });
        } catch (RuntimeException $e) {
            if ($errors === []) {
                throw $e;
            }

            return ['saved' => 0, 'errors' => $errors];
        }

        return ['saved' => count($valid), 'errors' => []];
    }
}
