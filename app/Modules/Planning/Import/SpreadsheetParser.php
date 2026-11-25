<?php

namespace App\Modules\Planning\Import;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads an .xlsx or .csv file into normalized rows:
 *   ['label' => category, 'month' => 'Y-m', 'member' => ?string, 'amount' => '123.45']
 *
 * Two layouts are recognised:
 *  - grid:  one row per category, one column per month (planning sheet);
 *  - table: columns Month | Category | (Member) | Amount (the CSV template).
 *
 * Cell contents are never logged.
 */
class SpreadsheetParser
{
    public const MAX_ROWS = 2000;

    /** month name (FR/EN, accents removed, lower case) => month number */
    private const MONTHS = [
        'jan' => 1, 'janv' => 1, 'janvier' => 1, 'january' => 1,
        'feb' => 2, 'fev' => 2, 'fevr' => 2, 'fevrier' => 2, 'february' => 2,
        'mar' => 3, 'mars' => 3, 'march' => 3,
        'apr' => 4, 'avr' => 4, 'avril' => 4, 'april' => 4,
        'may' => 5, 'mai' => 5,
        'jun' => 6, 'juin' => 6, 'june' => 6,
        'jul' => 7, 'juil' => 7, 'juillet' => 7, 'july' => 7,
        'aug' => 8, 'aou' => 8, 'aout' => 8, 'august' => 8,
        'sep' => 9, 'sept' => 9, 'septembre' => 9, 'september' => 9,
        'oct' => 10, 'octobre' => 10, 'october' => 10,
        'nov' => 11, 'novembre' => 11, 'november' => 11,
        'dec' => 12, 'decembre' => 12, 'december' => 12,
    ];

    /** Row labels that are totals or results, not categories. */
    private const SKIP_LABELS = ['total', 'totaux', 'solde', 'deficit', 'surplus', 'balance', 'resultat', 'result', 'sous-total', 'subtotal'];

    /**
     * @return array{layout: string, rows: list<array{label: string, month: string, member: ?string, amount: string}>, skipped: int}
     */
    public function parse(string $path, string $extension, int $defaultYear): array
    {
        if ($extension === 'csv') {
            $reader = new Csv;
            $reader->setInputEncoding(Csv::GUESS_ENCODING);
            $reader->setDelimiter($this->guessDelimiter($path));
        } else {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(false);
        }
        $book = $reader->load($path);

        $best = ['layout' => 'none', 'rows' => [], 'skipped' => 0];
        foreach ($book->getAllSheets() as $sheet) {
            $result = $this->parseSheet($sheet, $defaultYear);
            if (count($result['rows']) > count($best['rows'])) {
                $best = $result;
            }
        }
        $book->disconnectWorksheets();

        return $best;
    }

    /**
     * @return array{layout: string, rows: list<array>, skipped: int}
     */
    private function parseSheet(Worksheet $sheet, int $defaultYear): array
    {
        $data = [];
        $maxRow = min($sheet->getHighestDataRow(), self::MAX_ROWS);
        $maxCol = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 60);
        for ($r = 1; $r <= $maxRow; $r++) {
            $row = [];
            for ($c = 1; $c <= $maxCol; $c++) {
                $cell = $sheet->getCell([$c, $r]);
                $value = $cell->getValue();
                if (is_string($value) && str_starts_with($value, '=')) {
                    try {
                        $value = $cell->getCalculatedValue();
                    } catch (\Throwable) {
                        $value = null;
                    }
                }
                $row[$c] = ['value' => $value, 'date' => ExcelDate::isDateTime($cell)];
            }
            $data[$r] = $row;
        }

        return $this->parseTable($data) ?? $this->parseGrid($data, $defaultYear) ?? ['layout' => 'none', 'rows' => [], 'skipped' => 0];
    }

    /**
     * Template layout: a header row with month, category and amount columns.
     */
    private function parseTable(array $data): ?array
    {
        foreach (array_slice($data, 0, 10, true) as $r => $row) {
            $cols = [];
            foreach ($row as $c => $cell) {
                $key = $this->normalize((string) $cell['value']);
                $cols[match (true) {
                    in_array($key, ['month', 'mois'], true) => 'month',
                    in_array($key, ['category', 'categorie'], true) => 'label',
                    in_array($key, ['member', 'membre', 'person', 'personne'], true) => 'member',
                    in_array($key, ['amount', 'montant'], true) => 'amount',
                    default => 'other'.$c,
                }] = $c;
            }
            if (! isset($cols['month'], $cols['label'], $cols['amount'])) {
                continue;
            }

            $rows = [];
            $skipped = 0;
            foreach ($data as $rr => $line) {
                if ($rr <= $r) {
                    continue;
                }
                $label = trim((string) ($line[$cols['label']]['value'] ?? ''));
                $month = $this->monthOf($line[$cols['month']] ?? null, null);
                $amount = $this->amountOf($line[$cols['amount']]['value'] ?? null);
                if ($label === '' && $amount === null) {
                    continue;
                }
                if ($label === '' || $month === null || $amount === null) {
                    $skipped++;

                    continue;
                }
                $member = isset($cols['member']) ? trim((string) ($line[$cols['member']]['value'] ?? '')) : '';
                $rows[] = ['label' => mb_substr($label, 0, 60), 'month' => $month, 'member' => $member === '' ? null : mb_substr($member, 0, 80), 'amount' => $amount];
            }

            return ['layout' => 'table', 'rows' => $rows, 'skipped' => $skipped];
        }

        return null;
    }

    /**
     * Planning layout: a header row with at least 3 month cells; each row
     * below has a category label left of the months and amounts under them.
     */
    private function parseGrid(array $data, int $defaultYear): ?array
    {
        foreach (array_slice($data, 0, 15, true) as $r => $row) {
            $months = [];
            foreach ($row as $c => $cell) {
                if ($m = $this->monthOf($cell, $defaultYear)) {
                    $months[$c] = $m;
                }
            }
            if (count($months) < 3) {
                continue;
            }

            $firstMonthCol = min(array_keys($months));
            $rows = [];
            $skipped = 0;
            foreach ($data as $rr => $line) {
                if ($rr <= $r) {
                    continue;
                }
                $label = '';
                for ($c = $firstMonthCol - 1; $c >= 1; $c--) {
                    $v = trim((string) ($line[$c]['value'] ?? ''));
                    if ($v !== '' && $this->amountOf($v) === null) {
                        $label = $v;
                        break;
                    }
                }
                if ($label === '' || $this->isSkippedLabel($label)) {
                    continue;
                }
                foreach ($months as $c => $month) {
                    $raw = $line[$c]['value'] ?? null;
                    if ($raw === null || $raw === '') {
                        continue;
                    }
                    $amount = $this->amountOf($raw);
                    if ($amount === null) {
                        $skipped++;

                        continue;
                    }
                    if ($amount === '0.00') {
                        continue;
                    }
                    $rows[] = ['label' => mb_substr($label, 0, 60), 'month' => $month, 'member' => null, 'amount' => $amount];
                }
            }

            return ['layout' => 'grid', 'rows' => $rows, 'skipped' => $skipped];
        }

        return null;
    }

    /**
     * @param  array{value: mixed, date: bool}|null  $cell
     */
    private function monthOf(?array $cell, ?int $defaultYear): ?string
    {
        if ($cell === null || $cell['value'] === null || $cell['value'] === '') {
            return null;
        }
        $value = $cell['value'];

        if ($cell['date'] && is_numeric($value)) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m');
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m');
        }

        $s = $this->normalize((string) $value);
        if (preg_match('/^(\d{4})-(\d{1,2})(-\d{1,2})?$/', $s, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return sprintf('%04d-%02d', $m[1], $m[2]);
        }
        if (preg_match('/^(\d{1,2})[\/.](\d{4})$/', $s, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            return sprintf('%04d-%02d', $m[2], $m[1]);
        }
        if (preg_match('/^([a-z]+)\.?\s*(\d{4})?$/', $s, $m) && isset(self::MONTHS[$m[1]])) {
            $year = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : $defaultYear;
            if ($year === null) {
                return null;
            }

            return sprintf('%04d-%02d', $year, self::MONTHS[$m[1]]);
        }

        return null;
    }

    /**
     * Exact 2-decimal string, or null when the cell is not an amount.
     * Spreadsheet numbers arrive as PHP floats; they are converted once, at
     * this boundary, and rounded half up to the cent.
     */
    private function amountOf(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_bool($value)) {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            if (! is_finite((float) $value)) {
                return null;
            }

            return (string) BigDecimal::of(sprintf('%.6F', $value))->toScale(2, RoundingMode::HALF_UP)->abs();
        }

        $s = str_replace(["\u{00A0}", "\u{202F}", ' ', '$', '€', '£'], '', trim((string) $value));
        if (str_contains($s, ',') && ! str_contains($s, '.')) {
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }
        if (! preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            return null;
        }

        return (string) BigDecimal::of($s)->toScale(2, RoundingMode::HALF_UP)->abs();
    }

    private function isSkippedLabel(string $label): bool
    {
        $l = $this->normalize($label);
        foreach (self::SKIP_LABELS as $skip) {
            if (str_starts_with($l, $skip)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'û' => 'u', 'ù' => 'u', 'ô' => 'o', 'î' => 'i', 'ç' => 'c']);

        return $s;
    }

    private function guessDelimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        $line = (string) fgets($handle);
        fclose($handle);

        return substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
    }
}
