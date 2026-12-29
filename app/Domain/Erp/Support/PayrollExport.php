<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Enums\PayslipLineKind as Kind;
use App\Domain\Erp\Models\EmployeeFile;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\PayslipLine;
use RuntimeException;

/**
 * A payroll as CSV, one line a person with their bank account, to fill in
 * a bank's transfer sheet or the wages file from. With a BOM so Excel
 * opens Arabic text correctly.
 */
class PayrollExport
{
    private const COLUMNS = [
        'person', 'id_number', 'bank', 'iban', 'basic', 'housing', 'other_pay', 'gross', 'absence', 'insurance', 'tax', 'advances',
        'other_deductions', 'net', 'employer', 'currency',
    ];

    public function csv(Payroll $payroll): string
    {
        $slips = $payroll->payslips()->with('lines')->get();
        $files = EmployeeFile::query()->whereIn('user_id', $slips->pluck('user_id')->filter())->get()->keyBy('user_id');
        $out = fopen('php://temp', 'r+');

        if ($out === false) {
            throw new RuntimeException('Could not start the CSV.');
        }

        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map(fn (string $column) => __('erp.payroll_columns.'.$column), self::COLUMNS), escape: '');

        foreach ($slips as $slip) {
            $sum = fn (Kind ...$kinds) => Money::sum($slip->lines->filter(fn (PayslipLine $line) => in_array($line->kind, $kinds, true))->pluck('amount'));
            $file = $files->get($slip->user_id);
            fputcsv($out, [
                self::text($slip->person_name),
                self::digits($file?->id_number),
                self::text((string) $file?->bank_name),
                (string) $file?->iban,
                $sum(Kind::Basic), $sum(Kind::Housing), $sum(Kind::Transport, Kind::Other, Kind::Overtime, Kind::Addition), $slip->gross,
                $sum(Kind::Absence, Kind::UnpaidLeave, Kind::SickLeave), $sum(Kind::Insurance), $sum(Kind::Tax, Kind::Levy), $sum(Kind::Advance), $sum(Kind::Deduction),
                $slip->net, $slip->employer, $payroll->currency,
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

    /**
     * Egypt's 14 digits would lose their end as a number in a spreadsheet.
     */
    private static function digits(?string $value): string
    {
        return $value !== null && preg_match('/^\d{12,}$/', $value) === 1 ? '="'.$value.'"' : self::text((string) $value);
    }
}
