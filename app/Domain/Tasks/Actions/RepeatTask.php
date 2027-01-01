<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Tasks\Enums\RepeatFrequency;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Models\TaskRepeat;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tasks that repeat. The next one is made on its start day (its due day
 * when it has no start), a copy of the latest: same words, people, labels
 * and subtasks, not done, with its dates moved on. So a change to the
 * latest task carries on to the ones after it.
 */
class RepeatTask
{
    public function __construct(private CurrentCompany $current, private CompanyCalendar $calendar, private CreateTask $create) {}

    /**
     * @param  array{frequency: string, ends_on?: string|null}  $data
     */
    public function set(Task $task, User $actor, array $data): TaskRepeat
    {
        if ($task->parent_id !== null) {
            throw ValidationException::withMessages(['frequency' => __('tasks.errors.repeat_subtask')]);
        }

        $frequency = RepeatFrequency::from($data['frequency']);
        $today = $this->today();
        $anchor = $this->calendar->date($task->starts_on ?? $task->due_on ?? $today);
        [$step, $next] = $this->next($frequency, $anchor, 0, $today);
        $ends = empty($data['ends_on']) ? null : $this->calendar->date($data['ends_on']);

        if ($ends && $ends->lessThan($next)) {
            throw ValidationException::withMessages(['ends_on' => __('tasks.errors.repeat_ends', ['day' => $next->toDateString()])]);
        }

        return TaskRepeat::query()->updateOrCreate(['task_id' => $task->id], [
            'company_id' => $task->company_id,
            'frequency' => $frequency,
            'anchor_on' => $anchor,
            'step' => $step,
            'next_on' => $next,
            'ends_on' => $ends,
            'created_by' => $actor->id,
        ]);
    }

    public function stop(Task $task): void
    {
        TaskRepeat::query()->where('task_id', $task->id)->delete();
    }

    /**
     * Makes every task whose day has come, in each company's time zone.
     *
     * @return int tasks made
     */
    public function due(): int
    {
        $made = 0;

        Company::query()->orderBy('id')->chunkById(100, function ($companies) use (&$made) {
            foreach ($companies as $company) {
                $made += (int) $this->current->runAs($company, fn () => $this->dueIn());
            }
        });

        return $made;
    }

    private function dueIn(): int
    {
        $today = $this->today();

        // An archived project's tasks wait until it's restored.
        return TaskRepeat::query()
            ->where('next_on', '<', $today->addDay()->toDateString())
            ->whereHas('task.project', fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('id')
            ->pluck('id')
            ->filter(fn (int $id) => $this->make($id, $today))
            ->count();
    }

    /**
     * One task a turn, however many days were missed: the latest of them.
     */
    private function make(int $id, CarbonImmutable $today): bool
    {
        return DB::transaction(function () use ($id, $today) {
            $repeat = TaskRepeat::query()->lockForUpdate()->with(['task.project', 'task.assignees', 'task.labels', 'task.subtasks.assignees', 'task.subtasks.labels', 'creator'])->find($id);

            if (! $repeat || $repeat->next_on->greaterThan($today)) {
                return false;
            }

            $day = $repeat->next_on;
            [$step, $next] = $this->next($repeat->frequency, $repeat->anchor_on, $repeat->step, $today);

            if ($repeat->frequency !== RepeatFrequency::Daily) {
                $day = $repeat->frequency->after($repeat->anchor_on, $step - 1);
            } elseif ($day->lessThan($today)) {
                $day = $this->calendar->isWorkDay($today) ? $today : $day;
            }

            if ($repeat->ends_on && $day->greaterThan($repeat->ends_on)) {
                $repeat->delete();

                return false;
            }

            $copy = $this->copy($repeat->task, $repeat->creator, $day);

            if ($repeat->ends_on && $next->greaterThan($repeat->ends_on)) {
                $repeat->delete();
            } else {
                $repeat->fill(['task_id' => $copy->id, 'step' => $step, 'next_on' => $next])->save();
            }

            return true;
        });
    }

    /**
     * The first turn after today, past $step.
     *
     * @return array{int, CarbonImmutable}
     */
    private function next(RepeatFrequency $frequency, CarbonImmutable $anchor, int $step, CarbonImmutable $today): array
    {
        if ($frequency === RepeatFrequency::Daily) {
            return [$step + 1, $this->calendar->workDaysAfter($anchor->max($today), 1)];
        }

        do {
            $day = $frequency->after($anchor, ++$step);
        } while ($day->lessThanOrEqualTo($today));

        return [$step, $day];
    }

    private function copy(Task $task, User $creator, CarbonImmutable $day): Task
    {
        // How far everything moves: the start, or the due date, lands on the day.
        $from = $task->starts_on ?? $task->due_on;
        $days = $from ? (int) $this->calendar->date($from)->diffInDays($day) : 0;
        $copy = $this->create->handle($task->project, $creator, [
            ...$this->fields($task, $days),
            // Without any date there would be no telling the copies apart.
            ...($from ? [] : ['due_on' => $day->toDateString()]),
            'milestone_id' => null,
        ]);

        foreach ($task->subtasks as $subtask) {
            $subtask->setRelation('project', $task->project);
            $this->create->handle($task->project, $creator, [...$this->fields($subtask, $days), 'parent_id' => $copy->id]);
        }

        return $copy;
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(Task $task, int $days): array
    {
        $moved = fn ($date) => $date ? $this->calendar->date($date)->addDays($days)->toDateString() : null;

        return [
            'title' => $task->title,
            'description' => $task->description,
            'type' => $task->type->value,
            'priority' => $task->priority->value,
            'story_points' => $task->story_points,
            'estimate_minutes' => $task->estimate_minutes,
            'starts_on' => $moved($task->starts_on),
            'due_on' => $moved($task->due_on),
            // Whoever left the company since is left out.
            'assignee_ids' => Membership::query()
                ->where('company_id', $task->company_id)
                ->where('status', MemberStatus::Active)
                ->whereIn('user_id', $task->assignees->modelKeys())
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
            'label_ids' => $task->labels->modelKeys(),
            // Kept as they are, so a choice taken away since doesn't stop it.
            'field_values' => $task->field_values,
        ];
    }

    private function today(): CarbonImmutable
    {
        return $this->calendar->date($this->calendar->today());
    }
}
