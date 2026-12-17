<?php

namespace App\Domain\Tasks\Queries;

use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Support\Workload;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The user's tasks across all active projects of the current company, in
 * four groups (T-116): overdue, today, upcoming (later or no due date) and
 * recently done. "Today" is the company's calendar day.
 */
class MyTasks
{
    public const DONE_LIMIT = 50;

    public function __construct(private Workload $workload) {}

    /**
     * @return array{overdue: Collection<int, Task>, today: Collection<int, Task>, upcoming: Collection<int, Task>, done: Collection<int, Task>}
     */
    public function for(User $user): array
    {
        $today = $this->workload->today()->toDateString();

        $base = fn () => Task::query()
            ->assignedTo($user)
            ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
            ->withListData();

        $open = $base()->open()->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('position')->get();

        return [
            'overdue' => $open->filter(fn (Task $t) => $t->due_on && $t->due_on->toDateString() < $today)->values(),
            'today' => $open->filter(fn (Task $t) => $t->due_on && $t->due_on->toDateString() === $today)->values(),
            'upcoming' => $open->filter(fn (Task $t) => ! $t->due_on || $t->due_on->toDateString() > $today)->values(),
            'done' => $base()->whereNotNull('completed_at')->latest('completed_at')->limit(self::DONE_LIMIT)->get(),
        ];
    }
}
