<?php

namespace App\Domain\Collaboration\Queries;

use App\Domain\Collaboration\Models\Activity;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Builder;

/**
 * The activity log of a task or a project, newest first (T-402). Each
 * entry carries the event and its values; the app turns it into a
 * sentence in the reader's language.
 */
class ActivityFeed
{
    public const PAGE = 50;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forTask(Task $task, string $projectKey, bool $withInternal = true): array
    {
        return $this->page($this->visible(Activity::query()->where('task_id', $task->id), $withInternal), $projectKey, null)['items'];
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, next: int|null}
     */
    public function forProject(Project $project, ?int $before = null, bool $withInternal = true): array
    {
        return $this->page($this->visible(Activity::query()->where('project_id', $project->id), $withInternal), $project->key, $before);
    }

    /**
     * Guests don't see the lines of internal comments (T-508).
     *
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    private function visible(Builder $query, bool $withInternal): Builder
    {
        return $withInternal ? $query : $query->where('internal', false);
    }

    /**
     * @param  Builder<Activity>  $query
     * @return array{items: array<int, array<string, mixed>>, next: int|null}
     */
    private function page(Builder $query, string $projectKey, ?int $before): array
    {
        $rows = $query
            ->with('user')
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')
            ->limit(self::PAGE + 1)
            ->get();

        $more = $rows->count() > self::PAGE;
        $rows = $rows->take(self::PAGE);

        return [
            'items' => $rows->map(fn (Activity $a) => [
                'id' => $a->id,
                'event' => $a->event,
                'properties' => (object) ($a->properties ?? []),
                'task' => isset($a->properties['number'])
                    ? ['id' => $a->task_id, 'ref' => $projectKey.'-'.$a->properties['number']]
                    : null,
                'user' => $a->user ? ['id' => $a->user->id, 'name' => $a->user->name, 'avatar_url' => $a->user->avatar_url] : null,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values()->all(),
            'next' => $more ? $rows->last()?->id : null,
        ];
    }
}
