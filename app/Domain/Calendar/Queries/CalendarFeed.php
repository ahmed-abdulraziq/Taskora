<?php

namespace App\Domain\Calendar\Queries;

use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Support\MeetingAccess;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Queries\MilestoneList;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Support\Workload;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What falls between two days (T-301 to T-304), for the Calendar and the
 * Timeline: meetings, tasks with their start and due dates, and
 * milestones, each with whether the reader may move it.
 *
 * Without a project, meetings are the reader's own (organized or
 * invited); with one, every meeting of that project the reader can open.
 */
class CalendarFeed
{
    /** At most this many tasks and milestones in one range. */
    public const LIMIT = 500;

    /** @var array<int, bool> */
    private array $editable = [];

    public function __construct(
        private ProjectAccess $projects,
        private MeetingAccess $meetings,
        private MilestoneList $milestoneList,
        private Workload $workload,
    ) {}

    /**
     * @param  string  $from  First day, Y-m-d, in the company's time zone.
     * @param  string  $to  Last day, Y-m-d, included.
     * @return array{meetings: list<array<string, mixed>>, tasks: list<array<string, mixed>>, milestones: list<array<string, mixed>>}
     */
    public function between(User $user, string $timezone, string $from, string $to, ?Project $project = null, bool $mine = false): array
    {
        $this->editable = [];
        $after = CarbonImmutable::parse($to, 'UTC')->addDay()->toDateString();

        return [
            'meetings' => $this->meetings($user, $timezone, $from, $after, $project),
            'tasks' => $this->tasks($user, $from, $to, $after, $project, $mine),
            'milestones' => $this->milestones($user, $from, $after, $project),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function meetings(User $user, string $timezone, string $from, string $after, ?Project $project): array
    {
        $start = CarbonImmutable::parse($from, $timezone)->utc();
        $end = CarbonImmutable::parse($after, $timezone)->utc();

        return array_values(Meeting::query()
            ->with('project')
            ->where('status', '!=', MeetingStatus::Cancelled->value)
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->when(
                $project,
                fn (Builder $q) => $q->where('project_id', $project?->id)
                    ->when(! $this->meetings->managesAll(), fn (Builder $q) => $q->for($user)),
                fn (Builder $q) => $q->for($user),
            )
            ->orderBy('starts_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Meeting $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'starts_at' => $m->starts_at->toIso8601String(),
                'ends_at' => $m->ends_at->toIso8601String(),
                'provider' => $m->provider->value,
                'location' => $m->location,
                'join_url' => $m->join_url,
                'recurring' => $m->series_id !== null,
                'project' => $this->projectOf($m->project),
                'can_edit' => $this->meetings->canEdit($user, $m),
            ])
            ->all());
    }

    /**
     * Tasks that start, end or run through the range.
     *
     * @return list<array<string, mixed>>
     */
    private function tasks(User $user, string $from, string $to, string $after, ?Project $project, bool $mine): array
    {
        // Dates are compared as text: SQLite keeps a time after them.
        $tasks = Task::query()
            ->with(['project', 'assignees'])
            ->whereIn('project_id', $this->projectIds($user, $project))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('due_on', '>=', $from)->where('due_on', '<', $after))
                ->orWhere(fn (Builder $q) => $q->where('starts_on', '>=', $from)->where('starts_on', '<', $after))
                ->orWhere(fn (Builder $q) => $q->where('starts_on', '<', $from)->where('due_on', '>=', $after)))
            ->when($mine, fn (Builder $q) => $q->assignedTo($user))
            ->orderByRaw('coalesce(starts_on, due_on)')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();

        $this->loadAccess($user, $tasks->pluck('project'));

        return array_values($tasks->map(fn (Task $t) => [
            'id' => $t->id,
            'ref' => $t->ref,
            'title' => $t->title,
            'starts_on' => $t->starts_on?->toDateString(),
            'due_on' => $t->due_on?->toDateString(),
            'milestone_id' => $t->milestone_id,
            'is_done' => $t->completed_at !== null,
            'is_overdue' => $this->workload->isOverdue($t),
            'project' => $this->projectOf($t->project),
            'assignees' => $t->assignees->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'avatar_url' => $u->avatar_url])->values()->all(),
            'can_edit' => $this->canEdit($user, $t->project),
        ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function milestones(User $user, string $from, string $after, ?Project $project): array
    {
        $milestones = Milestone::query()
            ->with('project')
            ->withProgress()
            ->whereIn('project_id', $this->projectIds($user, $project))
            ->where('due_on', '>=', $from)
            ->where('due_on', '<', $after)
            ->orderBy('due_on')
            ->limit(self::LIMIT)
            ->get();

        $this->loadAccess($user, $milestones->pluck('project'));

        return array_values($milestones->map(fn (Milestone $m) => [
            ...$this->milestoneList->present($m),
            'project' => $this->projectOf($m->project),
            'can_edit' => $this->canEdit($user, $m->project) && ! $this->projects->isGuest($user, $m->company_id),
        ])->all());
    }

    /**
     * The open projects whose dates the reader sees: the one asked for if
     * they can see it, otherwise every one they can see.
     *
     * @return Builder<Project>
     */
    private function projectIds(User $user, ?Project $project): Builder
    {
        return $this->projects->visibleProjects($user)
            ->whereNull('archived_at')
            ->when($project, fn (Builder $q) => $q->whereKey($project?->id))
            ->select('projects.id');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Project>  $projects
     */
    private function loadAccess(User $user, \Illuminate\Support\Collection $projects): void
    {
        $this->projects->loadRoles($user, new Collection($projects->unique('id')->values()->all()));
    }

    private function canEdit(User $user, Project $project): bool
    {
        return $this->editable[$project->id] ??= $this->projects->canEdit($user, $project);
    }

    /**
     * @return array{id: int, key: string, name: string, color: string}|null
     */
    private function projectOf(?Project $project): ?array
    {
        return $project ? [
            'id' => $project->id,
            'key' => $project->key,
            'name' => $project->name,
            'color' => $project->color,
        ] : null;
    }
}
