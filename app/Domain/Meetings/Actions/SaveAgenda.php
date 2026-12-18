<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Models\Meeting;
use Illuminate\Support\Facades\DB;

/**
 * The agenda before the meeting (T-311): the list as sent, in order.
 */
class SaveAgenda
{
    /**
     * @param  list<array{title: string, duration_minutes?: int|null}>  $items
     */
    public function handle(Meeting $meeting, array $items): void
    {
        DB::transaction(function () use ($meeting, $items) {
            $meeting->agendaItems()->delete();

            foreach (array_values($items) as $i => $item) {
                $meeting->agendaItems()->create([
                    'company_id' => $meeting->company_id,
                    'title' => trim($item['title']),
                    'duration_minutes' => $item['duration_minutes'] ?? null,
                    'position' => $i,
                ]);
            }
        });
    }
}
