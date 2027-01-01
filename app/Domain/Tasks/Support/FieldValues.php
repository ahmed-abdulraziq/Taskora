<?php

namespace App\Domain\Tasks\Support;

use App\Domain\Projects\Enums\TaskFieldKind;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskField;
use Illuminate\Validation\ValidationException;

/**
 * Checks what a task is given for its project's own fields.
 */
class FieldValues
{
    /**
     * The task's values with the given ones in place. A field left out
     * keeps its value; an empty one loses it.
     *
     * @param  array<int|string, mixed>  $given  by field id
     * @param  array<int|string, string|int|float|bool>  $current
     * @return array<int|string, string|int|float|bool>|null
     */
    public function merge(Project $project, array $given, array $current = []): ?array
    {
        $fields = $project->taskFields()->get()->keyBy('id');

        foreach ($given as $id => $value) {
            $field = $fields->get((int) $id);

            if (! $field) {
                throw ValidationException::withMessages(['fields' => __('projects.fields.errors.unknown')]);
            }

            if (is_string($value)) {
                $value = trim($value);
            }

            // Left as it was, even a choice taken away since.
            if (array_key_exists($field->id, $current) && $current[$field->id] === $value) {
                continue;
            }

            if ($value === null || $value === '' || ($field->kind === TaskFieldKind::Check && ! filter_var($value, FILTER_VALIDATE_BOOLEAN))) {
                unset($current[$field->id]);

                continue;
            }

            $current[$field->id] = $this->checked($field, $value);
        }

        ksort($current);

        return $current === [] ? null : $current;
    }

    private function checked(TaskField $field, mixed $value): string|int|float|bool
    {
        $clean = match ($field->kind) {
            TaskFieldKind::Check => true,
            TaskFieldKind::Text => is_string($value) && mb_strlen($value) <= 500 ? $value : (is_int($value) || is_float($value) ? (string) $value : null),
            TaskFieldKind::Number => is_numeric($value) && abs((float) $value) < 1e12 ? $this->number($value) : null,
            TaskFieldKind::Date => is_string($value) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null,
            TaskFieldKind::Choice => in_array($value, $field->options, true) ? $value : null,
        };

        if ($clean === null) {
            throw ValidationException::withMessages(['fields' => __('projects.fields.errors.'.$field->kind->value, ['name' => $field->name])]);
        }

        return $clean;
    }

    private function number(mixed $value): int|float
    {
        $number = round((float) $value, 4);

        return floor($number) === $number ? (int) $number : $number;
    }
}
