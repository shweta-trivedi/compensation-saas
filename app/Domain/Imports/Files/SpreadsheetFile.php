<?php

namespace App\Domain\Imports\Files;

use DateTimeInterface;
use Illuminate\Support\LazyCollection;
use RuntimeException;
use Spatie\SimpleExcel\SimpleExcelReader;

/**
 * Reads an uploaded CSV or XLSX file: a header row followed by data rows.
 *
 *  - row numbers match the spreadsheet (header = row 1), blank rows are skipped
 *  - blank or duplicate headers get unique names ("Column 4", "Name (2)")
 *  - every value becomes a trimmed string (Excel dates -> "2024-03-15")
 */
final class SpreadsheetFile
{
    public const MAX_ROWS = 20000;

    public function __construct(
        private readonly string $absolutePath,
        private readonly string $type, // csv | xlsx
    ) {}

    /**
     * Prepare an uploaded CSV in place: convert to UTF-8 and strip a byte-order mark,
     * so names like "José" and "Zoë" survive whatever program exported the file.
     */
    public static function normalizeCsvEncoding(string $absolutePath): void
    {
        $contents = (string) file_get_contents($absolutePath);
        $contents = (string) preg_replace('/^\xEF\xBB\xBF/', '', $contents);

        if (str_starts_with($contents, "\xFF\xFE") || str_starts_with($contents, "\xFE\xFF")) {
            $contents = (string) mb_convert_encoding(substr($contents, 2), 'UTF-8', str_starts_with($contents, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
        } elseif (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = (string) mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        file_put_contents($absolutePath, $contents);
    }

    /**
     * @return list<string>
     */
    public function headers(): array
    {
        foreach ($this->rawRows() as $cells) {
            if ($this->isBlank($cells)) {
                continue;
            }

            return $this->uniqueHeaders($cells);
        }

        throw new RuntimeException('The file is empty.');
    }

    /**
     * Data rows keyed by header, with their spreadsheet row number as the key.
     *
     * @return LazyCollection<int, array<string, string|null>>
     */
    public function rows(): LazyCollection
    {
        return LazyCollection::make(function () {
            $headers = null;
            $rowNumber = 0;
            $count = 0;

            foreach ($this->rawRows() as $cells) {
                $rowNumber++;

                if ($this->isBlank($cells)) {
                    continue;
                }

                if ($headers === null) {
                    $headers = $this->uniqueHeaders($cells);

                    continue;
                }

                if (++$count > self::MAX_ROWS) {
                    throw new RuntimeException('The file has more than '.number_format(self::MAX_ROWS).' rows.');
                }

                $row = [];
                foreach ($headers as $i => $header) {
                    $row[$header] = $this->stringValue($cells[$i] ?? null);
                }

                yield $rowNumber => $row;
            }
        });
    }

    /**
     * @return LazyCollection<int, list<mixed>>
     */
    private function rawRows(): LazyCollection
    {
        $reader = SimpleExcelReader::create($this->absolutePath, $this->type)
            ->noHeaderRow()
            ->preserveEmptyRows();

        if ($this->type === 'csv') {
            $reader->useDelimiter($this->detectDelimiter());
        }

        /** @var LazyCollection<int, list<mixed>> $rows */
        $rows = $reader->getRows()->map(fn (array $cells) => array_values($cells));

        return $rows;
    }

    private function detectDelimiter(): string
    {
        $handle = fopen($this->absolutePath, 'r');
        $firstLine = $handle ? (string) fgets($handle) : '';
        if ($handle) {
            fclose($handle);
        }

        $counts = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * @param  list<mixed>  $cells
     */
    private function isBlank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($this->stringValue($cell) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<mixed>  $cells
     * @return list<string>
     */
    private function uniqueHeaders(array $cells): array
    {
        $headers = [];
        $seen = [];

        foreach ($cells as $i => $cell) {
            $name = $this->stringValue($cell) ?? 'Column '.($i + 1);
            $base = $name;
            $n = 2;

            while (isset($seen[mb_strtolower($name)])) {
                $name = "{$base} ({$n})";
                $n++;
            }

            $seen[mb_strtolower($name)] = true;
            $headers[] = $name;
        }

        return $headers;
    }

    private function stringValue(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_float($value)) {
            $value = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        }

        if (is_bool($value)) {
            $value = $value ? 'TRUE' : 'FALSE';
        }

        if (! is_scalar($value)) {
            return null;
        }

        // Unicode-aware trim (also removes non-breaking spaces) without damaging characters like "à".
        $value = (string) preg_replace('/^[\s\x{A0}\x{FEFF}]+|[\s\x{A0}\x{FEFF}]+$/u', '', (string) $value);

        return $value === '' ? null : $value;
    }
}
