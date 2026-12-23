<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Models\ErpSettings;
use RuntimeException;

/**
 * The journal as CSV, one line for each side of an entry, for an
 * accounting program to import. With a BOM so Excel opens Arabic text
 * correctly.
 */
class JournalExport
{
    private const COLUMNS = ['entry', 'day', 'kind', 'reference', 'code', 'account', 'about', 'debit', 'credit', 'currency'];

    /**
     * @param  list<array{day: string, kind: string, reference: string, about: string, lines: list<array{account: string, amount: string}>}>  $entries
     */
    public function csv(array $entries, ErpSettings $settings): string
    {
        $out = fopen('php://temp', 'r+');

        if ($out === false) {
            throw new RuntimeException('Could not start the CSV.');
        }

        $codes = Accounts::codes($settings);
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map(fn (string $column) => __('erp.journal_columns.'.$column), self::COLUMNS), escape: '');

        foreach ($entries as $i => $entry) {
            foreach ($entry['lines'] as $line) {
                $debit = Money::compare($line['amount'], 0) > 0;
                fputcsv($out, [
                    $i + 1, $entry['day'], __('erp.journal_kinds.'.$entry['kind']), $entry['reference'],
                    self::text($codes[$line['account']]), Accounts::name($line['account']), self::text($entry['about']),
                    $debit ? $line['amount'] : '0.00', $debit ? '0.00' : Money::minus(0, $line['amount']), $settings->currency,
                ], escape: '');
            }
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * What starts like a formula is kept as text by spreadsheets.
     */
    private static function text(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
