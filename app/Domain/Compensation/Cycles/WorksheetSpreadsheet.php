<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Imports\Files\SpreadsheetFile;
use App\Domain\Organization\Models\Grade;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\SimpleExcel\SimpleExcelWriter;

/**
 * Worksheet download and upload (P2-D8). The upload goes through the same checks as typing
 * in the worksheet, and is all or nothing.
 */
final class WorksheetSpreadsheet
{
    public const EDITABLE = ['Merit %', 'Merit amount', 'Promotion amount', 'New grade', 'Market adjustment', 'Comment'];

    /**
     * @param  Collection<int, CycleParticipant>  $rows  with employee, manager, grade, newGrade and rating loaded
     */
    public static function write(string $path, Collection $rows, MeritGrid $grid): void
    {
        $writer = SimpleExcelWriter::create($path);
        foreach ($rows as $p) {
            $guideline = $grid->guidelineFor($p);
            $writer->addRow([
                'Row ID' => $p->id,
                'Employee ID' => $p->employee->employee_code,
                'Name' => $p->employee->full_name,
                'Manager' => $p->manager->full_name ?? '',
                'Grade' => $p->grade->code ?? '',
                'Country' => $p->country_code ?? '',
                'Currency' => $p->currency ?? '',
                'Current salary' => $p->base_salary ?? '',
                'Compa-ratio' => $p->compa_ratio ?? '',
                'Rating' => $p->rating->label ?? $p->rating_text ?? '',
                'Guideline %' => $guideline['guideline'] ?? '',
                'Min %' => $guideline['min'] ?? '',
                'Max %' => $guideline['max'] ?? '',
                'Merit %' => $p->merit_percent !== null ? rtrim(rtrim($p->merit_percent, '0'), '.') : '',
                'Merit amount' => $p->merit_amount ?? '',
                'Promotion amount' => $p->promotion_amount ?? '',
                'New grade' => $p->newGrade->code ?? '',
                'Market adjustment' => $p->adjustment_amount ?? '',
                'New salary' => $p->new_salary ?? '',
                'Status' => $p->status->label(),
                'Comment' => $p->comment ?? '',
            ]);
        }
        $writer->close();
    }

    /**
     * @return int rows changed
     *
     * @throws ValidationException with one message per problem row
     */
    public static function read(string $path, string $type, Workflow $workflow, WorksheetAccess $access): int
    {
        $file = new SpreadsheetFile($path, $type);
        try {
            $headers = $file->headers();
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        if (! in_array('Row ID', $headers, true)) {
            throw ValidationException::withMessages(['file' => 'The file needs the “Row ID” column. Start from a downloaded worksheet.']);
        }

        $grades = Grade::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtolower((string) $code) => $id]);
        $errors = [];
        $changes = [];

        try {
            $lines = $file->rows()->all();
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $ids = array_filter(array_map(fn ($r) => (int) ($r['Row ID'] ?? 0), $lines));
        $participants = CycleParticipant::query()->where('review_cycle_id', $access->cycle->id)->whereIn('id', $ids)
            ->with('employee')->get()->keyBy('id');

        foreach ($lines as $line => $row) {
            $participant = $participants->get((int) ($row['Row ID'] ?? 0));
            if ($participant === null) {
                $errors[] = "Row {$line}: unknown Row ID.";

                continue;
            }
            $input = self::input($row, $participant, $grades->all(), $line, $errors);
            if ($input === []) {
                continue;
            }
            if (! $access->canEdit($participant)) {
                $errors[] = "Row {$line} ({$participant->employee->full_name}): you cannot change this row now.";

                continue;
            }
            $changes[$line] = [$participant, $input];
        }

        if ($errors === []) {
            try {
                DB::transaction(function () use ($changes, $workflow): void {
                    foreach ($changes as $line => [$participant, $input]) {
                        $workflow->save($participant, $input, "line{$line}.", 'upload');
                    }
                });
            } catch (ValidationException $e) {
                foreach ($e->errors() as $key => $messages) {
                    $line = (int) str_replace('line', '', strstr($key, '.', true) ?: '0');
                    $errors[] = "Row {$line}: ".implode(' ', $messages);
                }
            }
        }

        if ($errors !== []) {
            $messages = [];
            foreach (array_slice($errors, 0, 100) as $i => $message) {
                $messages["upload.{$i}"] = $message;
            }
            throw ValidationException::withMessages($messages);
        }

        return count($changes);
    }

    /**
     * Changed values of one line, as worksheet input.
     *
     * @param  array<string, string|null>  $row
     * @param  array<string, int>  $grades  lower-case code => id
     * @param  list<string>  $errors
     * @return array<string, mixed>
     */
    private static function input(array $row, CycleParticipant $p, array $grades, int $line, array &$errors): array
    {
        $same = function (?string $file, ?string $stored): bool {
            $file = trim((string) $file);
            if ($file === '' || $stored === null) {
                return $file === '' && $stored === null;
            }
            try {
                return BigDecimal::of(str_replace([',', ' '], '', $file))->isEqualTo($stored);
            } catch (MathException) {
                return false;
            }
        };

        $input = [];
        if (array_key_exists('Merit %', $row) && ! $same($row['Merit %'], $p->merit_percent)) {
            $input['merit_percent'] = $row['Merit %'];
        } elseif (array_key_exists('Merit amount', $row) && ! $same($row['Merit amount'], $p->merit_amount)) {
            $input['merit_amount'] = $row['Merit amount'];
            $input['merit_percent'] = null;
        }
        foreach (['Promotion amount' => 'promotion_amount', 'Market adjustment' => 'adjustment_amount'] as $header => $field) {
            if (array_key_exists($header, $row) && ! $same($row[$header], $p->{$field})) {
                $input[$field] = $row[$header];
            }
        }
        if (array_key_exists('New grade', $row)) {
            $code = mb_strtolower(trim((string) $row['New grade']));
            $id = $code === '' ? null : ($grades[$code] ?? false);
            if ($id === false) {
                $errors[] = "Row {$line}: unknown grade “{$row['New grade']}”.";
            } elseif ($id !== $p->new_grade_id) {
                $input['new_grade_id'] = $id;
            }
        }
        if (array_key_exists('Comment', $row) && trim((string) $row['Comment']) !== (string) ($p->comment ?? '')) {
            $input['comment'] = $row['Comment'];
        }

        return $input;
    }
}
