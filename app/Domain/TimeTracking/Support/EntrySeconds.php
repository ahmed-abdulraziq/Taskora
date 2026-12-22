<?php

namespace App\Domain\TimeTracking\Support;

use Illuminate\Support\Facades\DB;

/**
 * The seconds of a time entry in SQL, counting a running timer up to now,
 * for reports that add up hours in the database.
 */
class EntrySeconds
{
    /**
     * Takes one binding: the current UTC time (see binding()).
     *
     * @return literal-string
     */
    public static function sql(): string
    {
        $running = match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(strftime('%s', ?) AS INTEGER) - CAST(strftime('%s', time_entries.started_at) AS INTEGER)",
            'pgsql' => 'CAST(EXTRACT(EPOCH FROM (CAST(? AS timestamp) - time_entries.started_at)) AS INTEGER)',
            default => 'TIMESTAMPDIFF(SECOND, time_entries.started_at, ?)',
        };

        return '(CASE WHEN time_entries.running_user_id IS NOT NULL THEN '.$running.' ELSE time_entries.duration_seconds END)';
    }

    /**
     * The binding sql() takes.
     *
     * @return list<string>
     */
    public static function binding(): array
    {
        return [now()->utc()->format('Y-m-d H:i:s')];
    }
}
