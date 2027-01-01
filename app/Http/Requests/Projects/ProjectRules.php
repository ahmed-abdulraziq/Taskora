<?php

namespace App\Http\Requests\Projects;

use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Projects\Enums\BudgetKind;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Enums\TaskFieldKind;
use App\Domain\Projects\Models\TaskField;
use App\Domain\Shared\Enums\Color;
use App\Domain\Tasks\Enums\RepeatFrequency;
use App\Domain\Tasks\Enums\StatusCategory;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskType;
use Illuminate\Validation\Rule;

/**
 * Validation rules shared by the web and API controllers, so both accept
 * exactly the same input.
 */
class ProjectRules
{
    /**
     * @return array<string, mixed>
     */
    public static function project(int $companyId, ?int $ignoreId = null, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:100'],
            'key' => [
                $required, 'string', 'min:2', 'max:10', 'regex:/^[A-Za-z][A-Za-z0-9]*$/',
                Rule::unique('projects', 'key')->where('company_id', $companyId)->ignore($ignoreId),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'color' => ['nullable', Rule::enum(Color::class)],
            'status' => ['nullable', Rule::enum(ProjectStatus::class)],
            'starts_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'team_ids' => ['nullable', 'array', 'max:50'],
            'team_ids.*' => ['integer'],
            'client_id' => ['nullable', 'integer'],
            // Only read when a project is made.
            'template_id' => ['nullable', 'integer'],
            'billable' => ['sometimes', 'boolean'],
            'github_merge_status_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function budget(): array
    {
        return [
            'kind' => ['required', Rule::enum(BudgetKind::class)],
            'total' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:999999999'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function member(): array
    {
        return [
            'user_id' => ['required', 'integer'],
            'role' => ['required', Rule::enum(ProjectRole::class)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'color' => ['required', Rule::enum(Color::class)],
            'category' => ['required', Rule::enum(StatusCategory::class)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function label(int $projectId, ?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:40', Rule::unique('labels', 'name')->where('project_id', $projectId)->ignore($ignoreId)],
            'color' => ['required', Rule::enum(Color::class)],
        ];
    }

    /**
     * Task fields. On update every field is optional (the drawer saves one
     * at a time).
     *
     * @return array<string, mixed>
     */
    public static function task(bool $partial = false): array
    {
        return [
            'title' => [$partial ? 'sometimes' : 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'type' => ['sometimes', Rule::enum(TaskType::class)],
            'priority' => ['sometimes', Rule::enum(TaskPriority::class)],
            'story_points' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'estimate_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'starts_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date'],
            'status_id' => ['sometimes', 'nullable', 'integer'],
            'parent_id' => $partial ? ['prohibited'] : ['nullable', 'integer'],
            'milestone_id' => ['sometimes', 'nullable', 'integer'],
            'sprint_id' => ['sometimes', 'nullable', 'integer'],
            'assignee_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'assignee_ids.*' => ['integer'],
            'label_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'label_ids.*' => ['integer'],
            // The project's own fields, by their id.
            'fields' => ['sometimes', 'nullable', 'array', 'max:'.TaskField::MAX],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function taskField(int $projectId, ?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('task_fields', 'name')->where('project_id', $projectId)->ignore($ignoreId)],
            ...($ignoreId ? [] : ['kind' => ['required', Rule::enum(TaskFieldKind::class)]]),
            'options' => ['nullable', 'array', 'max:50'],
            'options.*' => ['nullable', 'string', 'max:100'],
            'on_list' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function milestone(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'due_on' => [$required, 'date'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function sprint(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:120'],
            'goal' => ['sometimes', 'nullable', 'string', 'max:500'],
            'starts_on' => [$required, 'date_format:Y-m-d'],
            'ends_on' => [$required, 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function team(int $companyId, ?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('teams', 'name')->where('company_id', $companyId)->ignore($ignoreId)],
            'description' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', Rule::enum(Color::class)],
            'lead_user_id' => ['nullable', 'integer'],
            'member_ids' => ['nullable', 'array', 'max:200'],
            'member_ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function template(): array
    {
        return ['name' => ['required', 'string', 'max:100']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function repeat(): array
    {
        return [
            'frequency' => ['required', Rule::enum(RepeatFrequency::class)],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
