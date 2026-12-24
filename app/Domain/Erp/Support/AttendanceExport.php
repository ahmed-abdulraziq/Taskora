<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Models\Membership;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * A month of attendance as CSV, one line a person, with a BOM so Excel
 * opens Arabic text correctly.
 */
class AttendanceExport
{
    private const COLUMNS = ['person', 'department', 'present', 'late', 'late_minutes', 'absent', 'leave', 'hours', 'forgotten', 'home'];

    /**
     * @param  Collection<int, Membership>  $people
     * @param  array<int, array{totals: array<string, int|float>}>  $sheets  from AttendanceSheet::month()
     */
    public function csv(Collection $people, array $sheets): string
    {
        $out = fopen('php://temp', 'r+');

        if ($out === false) {
            throw new RuntimeException('Could not start the CSV.');
        }

        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map(fn (string $column) => __('erp.attendance_columns.'.$column), self::COLUMNS), escape: '');

        foreach ($people as $person) {
            $totals = $sheets[$person->user_id]['totals'];
            fputcsv($out, [
                self::text($person->user->name),
                self::text($person->department->name ?? ''),
                $totals['present'], $totals['late'], $totals['late_minutes'], $totals['absent'], $totals['leave'],
                Money::hours((int) $totals['seconds']),
                $totals['forgotten'],
                $totals['home'],
            ], escape: '');
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * A name that starts like a formula is kept as text by spreadsheets.
     */
    private static function text(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
