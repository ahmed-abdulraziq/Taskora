<?php

namespace App\Domain\Erp\Support;

use RuntimeException;

/**
 * The profit table as CSV, with a BOM so Excel opens Arabic text
 * correctly. The cost's parts are there only for someone who sees them.
 */
class ProfitExport
{
    /**
     * @param  array<string, mixed>  $report  from ProfitReport::run()
     */
    public function csv(array $report, string $currency): string
    {
        $out = fopen('php://temp', 'r+');

        if ($out === false) {
            throw new RuntimeException('Could not start the CSV.');
        }

        $detailed = $report['totals']['labor'] !== null;
        $columns = ['client', 'project', 'revenue', ...($detailed ? ['hours', 'labor', 'expenses', 'goods'] : []), 'cost', 'profit', 'margin', 'unbilled', 'currency'];
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map(fn (string $column) => __('erp.profit_columns.'.$column), $columns), escape: '');

        foreach ($report['rows'] as $row) {
            $values = [
                ...$row,
                'client' => self::text($row['client']['name'] ?? __('clients.no_client')),
                'project' => self::text($row['project'] ? $row['project']['name'].' ('.$row['project']['key'].')' : ''),
                'hours' => Money::hours($row['seconds']),
                'currency' => $currency,
            ];
            fputcsv($out, array_map(fn (string $column) => $values[$column] ?? '', $columns), escape: '');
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
