<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Projects\Models\Label;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Domain\Projects\Models\TaskField;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a project as a template and fills a new project from one. People,
 * comments, files, time and what's done stay with the project they're in.
 */
class ManageProjectTemplate
{
    /** The most tasks a template holds, subtasks included. */
    public const MAX_TASKS = 300;

    /** The most templates a company keeps. */
    public const MAX_TEMPLATES = 50;

    public function __construct(private CompanyCalendar $calendar, private CreateTask $create) {}

    /**
     * Saving with a name that's taken replaces that template.
     */
    public function save(Project $project, User $actor, string $name): ProjectTemplate
    {
        $tasks = $project->tasks()->with('labels:id')->orderBy('position')->orderBy('id')->get();

        if ($tasks->count() > self::MAX_TASKS) {
            throw ValidationException::withMessages(['name' => __('projects.templates.errors.too_many_tasks', ['max' => self::MAX_TASKS])]);
        }

        $others = ProjectTemplate::query()->where('name', '!=', $name)->count();

        if ($others >= self::MAX_TEMPLATES) {
            throw ValidationException::withMessages(['name' => __('projects.templates.errors.too_many', ['max' => self::MAX_TEMPLATES])]);
        }

        $statuses = $project->statuses()->get();
        $labels = $project->labels()->get();
        $fields = $project->taskFields()->get();
        $fieldAt = $fields->pluck('id')->flip();
        $milestones = $project->milestones()->get();
        // Days are counted from the project's start, or from its first date.
        $start = $project->starts_on ?? collect([
            ...$tasks->pluck('starts_on'), ...$tasks->pluck('due_on'), ...$milestones->pluck('due_on'),
        ])->filter()->min();
        $day = fn (?CarbonInterface $date) => $date && $start ? (int) $this->calendar->date($start)->diffInDays($this->calendar->date($date)) : null;
        $statusAt = $statuses->pluck('id')->flip();
        $labelAt = $labels->pluck('id')->flip();
        $milestoneAt = $milestones->pluck('id')->flip();
        $children = $tasks->groupBy('parent_id');
        $first = $statuses->first();

        $describe = fn (Task $task): array => [
            'title' => $task->title,
            'description' => $task->description,
            'type' => $task->type->value,
            'priority' => $task->priority->value,
            'story_points' => $task->story_points,
            'estimate_minutes' => $task->estimate_minutes,
            'starts' => $day($task->starts_on),
            'due' => $day($task->due_on),
            // Finished work starts over; anything else keeps its column.
            'status' => $task->isDone() ? $statusAt[$first->id] ?? 0 : $statusAt[$task->status_id] ?? 0,
            'labels' => $task->labels->map(fn (Label $label) => $labelAt[$label->id] ?? null)->filter(fn ($at) => $at !== null)->values()->all(),
            'fields' => collect($task->field_values ?? [])->mapWithKeys(fn ($value, $id) => isset($fieldAt[$id]) ? ['f'.$fieldAt[$id] => $value] : [])->all(),
            'milestone' => $task->milestone_id === null ? null : $milestoneAt[$task->milestone_id] ?? null,
        ];

        return ProjectTemplate::query()->updateOrCreate(['company_id' => $project->company_id, 'name' => $name], [
            'content' => [
                'description' => $project->description,
                'icon' => $project->icon,
                'color' => $project->color,
                'statuses' => $statuses->map(fn (TaskStatus $s) => ['name' => $s->name, 'color' => $s->color, 'category' => $s->category->value])->all(),
                'labels' => $labels->map(fn (Label $l) => ['name' => $l->name, 'color' => $l->color])->all(),
                'fields' => $fields->map(fn (TaskField $f) => ['name' => $f->name, 'kind' => $f->kind->value, 'options' => $f->options, 'on_list' => $f->on_list, 'position' => $f->position])->all(),
                'milestones' => $milestones->map(fn (Milestone $m) => ['name' => $m->name, 'description' => $m->description, 'due' => $day($m->due_on)])->all(),
                'tasks' => $tasks->whereNull('parent_id')->values()->map(fn (Task $task) => [
                    ...$describe($task),
                    'subtasks' => ($children[$task->id] ?? collect())->map($describe)->values()->all(),
                ])->all(),
            ],
            'tasks_count' => $tasks->count(),
            'created_by' => $actor->id,
        ]);
    }

    public function delete(ProjectTemplate $template): void
    {
        $template->delete();
    }

    /**
     * The template's own statuses, in place of the default ones.
     *
     * @return list<array{name: string, color: string, category: string}>
     */
    public function statuses(ProjectTemplate $template): array
    {
        return array_values($template->content['statuses'] ?? []);
    }

    /**
     * Fills a project just made: its labels, milestones and tasks, counted
     * from the project's start day, or from today.
     */
    public function fill(Project $project, ProjectTemplate $template, User $creator): void
    {
        DB::transaction(function () use ($project, $template, $creator) {
            $content = $template->content;
            $start = $this->calendar->date($project->starts_on ?? $this->calendar->today());
            $day = fn (?int $days) => $days === null ? null : $start->addDays($days)->toDateString();
            $statuses = $project->statuses()->pluck('id')->all();
            $labels = [];
            $milestones = [];
            $fields = [];

            foreach ($content['fields'] ?? [] as $at => $field) {
                $fields['f'.$at] = $project->taskFields()->create(['company_id' => $project->company_id, ...$field])->id;
            }

            foreach ($content['labels'] ?? [] as $label) {
                $labels[] = $project->labels()->create(['company_id' => $project->company_id, ...$label])->id;
            }

            foreach ($content['milestones'] ?? [] as $milestone) {
                $milestones[] = $project->milestones()->create([
                    'company_id' => $project->company_id,
                    'name' => $milestone['name'],
                    'description' => $milestone['description'],
                    'due_on' => $day($milestone['due'] ?? 0),
                    'created_by' => $creator->id,
                ])->id;
            }

            $held = function (array $values) use ($fields): array {
                $out = [];

                foreach ($values as $at => $value) {
                    if (isset($fields[$at])) {
                        $out[$fields[$at]] = $value;
                    }
                }

                return $out;
            };

            $make = fn (array $task, ?int $parent = null): Task => $this->create->handle($project, $creator, [
                ...array_intersect_key($task, array_flip(['title', 'description', 'type', 'priority', 'story_points', 'estimate_minutes'])),
                'starts_on' => $day($task['starts']),
                'due_on' => $day($task['due']),
                'status_id' => $statuses[$task['status']] ?? null,
                'milestone_id' => $task['milestone'] === null ? null : $milestones[$task['milestone']] ?? null,
                'label_ids' => array_map(fn (int $at) => $labels[$at], $task['labels']),
                'parent_id' => $parent,
                'field_values' => $held($task['fields'] ?? []),
            ]);

            foreach ($content['tasks'] ?? [] as $task) {
                $made = $make($task);

                foreach ($task['subtasks'] as $subtask) {
                    $make($subtask, $made->id);
                }
            }
        });
    }
}
