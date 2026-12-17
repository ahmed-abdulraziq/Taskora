<?php

namespace App\Http\Requests\Time;

use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Validation shared by the web and API time controllers, and the lookup
 * of the task that time goes on (by id or by reference such as VTX-12).
 */
class TimeRules
{
    /** Longest single entry or cell: a full day. */
    public const MAX_MINUTES = 1440;

    /**
     * @return array<string, mixed>
     */
    public static function task(bool $required = true): array
    {
        return [
            'task_id' => [$required ? 'required_without:task' : 'nullable', 'integer'],
            'task' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function timer(): array
    {
        return [
            ...self::task(),
            'note' => ['nullable', 'string', 'max:500'],
            'billable' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function entry(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            ...self::task(! $partial),
            'spent_on' => [$required, 'date_format:Y-m-d'],
            'minutes' => [$required, 'integer', 'min:1', 'max:'.self::MAX_MINUTES],
            'note' => ['nullable', 'string', 'max:500'],
            'billable' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function cell(): array
    {
        return [
            ...self::task(),
            'day' => ['required', 'date_format:Y-m-d'],
            'minutes' => ['required', 'integer', 'min:0', 'max:'.self::MAX_MINUTES],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function report(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'project_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * The task named by task_id or task (a reference), which the user must
     * be allowed to track time on. Null when neither was sent.
     *
     * @param  array<string, mixed>  $data
     */
    public static function resolveTask(array $data, bool $required = true): ?Task
    {
        $task = null;

        if (! empty($data['task_id'])) {
            $task = Task::query()->with('project')->find((int) $data['task_id']);
        } elseif (! empty($data['task'])) {
            $task = Task::query()->with('project')->whereRef((string) $data['task'])->first();
        } elseif (! $required) {
            return null;
        }

        if (! $task) {
            throw ValidationException::withMessages(['task_id' => __('time.errors.unknown_task')]);
        }

        if (Gate::denies('logTime', $task)) {
            throw ValidationException::withMessages(['task_id' => __('time.errors.cannot_log')]);
        }

        return $task;
    }
}
