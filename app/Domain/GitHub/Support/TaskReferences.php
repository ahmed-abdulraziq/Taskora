<?php

namespace App\Domain\GitHub\Support;

use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds the tasks a pull request or commit names (T-505): a project key
 * and a task number, such as VTX-123 in "VTX-123: fix the login page" or
 * in a branch such as feature/vtx-123-login. Only the current company's
 * projects are looked at.
 */
class TaskReferences
{
    /** At most this many tasks from one pull request or commit. */
    public const LIMIT = 20;

    /**
     * The references in the texts, in order, each once.
     *
     * @param  array<int, string|null>  $texts
     * @return list<array{0: string, 1: int}>
     */
    public function parse(array $texts): array
    {
        $found = [];

        foreach ($texts as $text) {
            if (! is_string($text) || $text === '') {
                continue;
            }

            preg_match_all('/(?<![A-Za-z0-9])([A-Za-z][A-Za-z0-9]{1,9})-(\d{1,9})(?![0-9])/', mb_substr($text, 0, 20000), $matches, PREG_SET_ORDER);

            foreach ($matches as $m) {
                $ref = strtoupper($m[1]).'-'.(int) $m[2];
                $found[$ref] = [strtoupper($m[1]), (int) $m[2]];

                if (count($found) >= self::LIMIT) {
                    break 2;
                }
            }
        }

        return array_values($found);
    }

    /**
     * The tasks behind the references, with their projects.
     *
     * @param  array<int, string|null>  $texts
     * @return Collection<int, Task>
     */
    public function tasks(array $texts): Collection
    {
        $refs = $this->parse($texts);
        /** @var Collection<int, Task> $tasks */
        $tasks = new Collection;

        if ($refs === []) {
            return $tasks;
        }

        $projects = Project::query()
            ->whereIn('key', array_values(array_unique(array_column($refs, 0))))
            ->get()
            ->keyBy('key');

        foreach ($refs as [$key, $number]) {
            $project = $projects->get($key);

            if (! $project instanceof Project) {
                continue;
            }

            $task = Task::query()->where('project_id', $project->id)->where('number', $number)->first();

            if ($task !== null) {
                $task->setRelation('project', $project);
                $tasks->push($task);
            }
        }

        return $tasks;
    }
}
