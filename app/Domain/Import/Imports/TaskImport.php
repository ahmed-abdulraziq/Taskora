<?php

namespace App\Domain\Import\Imports;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Membership;
use App\Domain\Import\Support\CellText;
use App\Domain\Import\Support\SheetImport;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskType;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Support\BulkTasks;
use App\Models\User;

/**
 * A project's tasks. People are named by email or by name, statuses and
 * labels as the project has them.
 */
class TaskImport extends SheetImport
{
    /** @var array<string, list<int>>|null */
    private ?array $people = null;

    /** @var array<string, int>|null */
    private ?array $statuses = null;

    /** @var array<string, int>|null */
    private ?array $labels = null;

    public function __construct(private Project $project) {}

    public function key(): string
    {
        return 'tasks';
    }

    public function columns(): array
    {
        return ['title', 'description', 'status', 'assignees', 'priority', 'type', 'starts_on', 'due_on', 'estimate_hours', 'story_points', 'labels'];
    }

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'starts_on' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'],
            'estimate_hours' => ['nullable', 'numeric', 'min:0', 'max:1600'],
            'story_points' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }

    protected function options(): array
    {
        return ['priority', 'type'];
    }

    protected function inspect(array $rows): array
    {
        // A file imported twice by mistake shouldn't double the project.
        $titles = Task::query()->where('project_id', $this->project->id)->pluck('title')
            ->mapWithKeys(fn ($title) => [mb_strtolower(trim((string) $title)) => true])->all();
        $priorities = $this->words('priorities', array_column(TaskPriority::cases(), 'value'));
        $types = $this->words('types', array_column(TaskType::cases(), 'value'));
        $out = [];

        foreach ($rows as $row) {
            foreach (['starts_on', 'due_on'] as $column) {
                if (($row[$column] ?? '') !== '') {
                    $row[$column] = CellText::date($row[$column]);
                }
            }

            foreach (['estimate_hours', 'story_points'] as $column) {
                if (($row[$column] ?? '') !== '') {
                    $row[$column] = CellText::number($row[$column]);
                }
            }

            $unknown = null;

            foreach (['priority' => $priorities, 'type' => $types] as $column => $options) {
                if (($row[$column] ?? '') !== '') {
                    $value = $this->pick($row[$column], $options);
                    $unknown ??= $value === null ? $column : null;
                    $row[$column] = $value ?? $row[$column];
                }
            }

            $error = match (true) {
                isset($titles[mb_strtolower($row['title'] ?? '')]) => 'taken',
                $unknown !== null => $unknown,
                ($row['status'] ?? '') !== '' && $this->statusId($row['status']) === null => 'status',
                default => $this->peopleError($row['assignees'] ?? '')
                    ?? ($this->labelIds($row['labels'] ?? '') === null ? 'label' : null),
            };

            $out[] = ['values' => $row, 'error' => $error === null ? null : $this->error($error)];
        }

        return $out;
    }

    protected function save(array $rows, User $actor): void
    {
        $create = app(CreateTask::class);

        // Everyone hears once about all of theirs, not once a task.
        app(BulkTasks::class)->run($this->project, $actor, function () use ($rows, $create, $actor) {
            foreach ($rows as $row) {
                $filled = array_filter($row, fn (string $value) => $value !== '');
                $status = isset($filled['status']) ? $this->statusId($filled['status']) : null;

                $create->handle($this->project, $actor, [
                    ...array_intersect_key($filled, array_flip(['title', 'description', 'priority', 'type', 'starts_on', 'due_on', 'story_points'])),
                    ...($status === null ? [] : ['status_id' => $status]),
                    'estimate_minutes' => isset($filled['estimate_hours']) ? (int) round((float) $filled['estimate_hours'] * 60) : null,
                    'assignee_ids' => $this->peopleIds($filled['assignees'] ?? ''),
                    'label_ids' => $this->labelIds($filled['labels'] ?? '') ?? [],
                ]);
            }
        });
    }

    protected function examples(): array
    {
        $day = now()->addWeek();

        return [
            [
                'title' => (string) __('imports.tasks.example.first'),
                'status' => (string) $this->project->statuses()->value('name'),
                'priority' => (string) (((array) __('imports.tasks.priorities.high'))[0] ?? 'high'),
                'type' => (string) (((array) __('imports.tasks.types.feature'))[0] ?? 'feature'),
                'starts_on' => $day->toDateString(),
                'due_on' => $day->addWeek()->toDateString(),
                'estimate_hours' => '6',
            ],
            ['title' => (string) __('imports.tasks.example.second')],
        ];
    }

    /**
     * The project's status with this name, or the first one of what the
     * words usually mean.
     */
    private function statusId(string $text): ?int
    {
        if ($this->statuses === null) {
            $this->statuses = [];
            $statuses = $this->project->statuses()->get();

            foreach ($statuses as $status) {
                $this->statuses[CellText::key($status->name)] ??= $status->id;
            }

            foreach (TaskStatus::DEFAULTS as $default) {
                $id = $statuses->firstWhere('category', $default['category'])?->id;

                foreach ($this->words('statuses', [$default['key']])[$default['key']] as $word) {
                    if ($id !== null) {
                        $this->statuses[CellText::key($word)] ??= $id;
                    }
                }
            }
        }

        return $this->statuses[CellText::key($text)] ?? null;
    }

    private function peopleError(string $text): ?string
    {
        $names = $this->split($text);

        foreach ($names as $name) {
            $found = count($this->people()[CellText::key($name)] ?? []);

            if ($found !== 1) {
                return $found === 0 ? 'person' : 'person_twice';
            }
        }

        return count($names) > 20 ? 'people_many' : null;
    }

    /**
     * @return list<int>
     */
    private function peopleIds(string $text): array
    {
        return array_map(fn (string $name) => $this->people()[CellText::key($name)][0], $this->split($text));
    }

    /**
     * Active members by email and by name.
     *
     * @return array<string, list<int>>
     */
    private function people(): array
    {
        if ($this->people === null) {
            $this->people = [];
            $members = Membership::query()->with('user:id,name,email')
                ->where('company_id', $this->project->company_id)
                ->where('status', MemberStatus::Active)
                ->get();

            foreach ($members as $member) {
                foreach (array_unique([CellText::key($member->user->email), CellText::key($member->user->name)]) as $key) {
                    $this->people[$key][] = $member->user_id;
                }
            }
        }

        return $this->people;
    }

    /**
     * @return list<int>|null null when one of them isn't the project's
     */
    private function labelIds(string $text): ?array
    {
        $this->labels ??= $this->project->labels()->pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [CellText::key((string) $name) => (int) $id])->all();
        $ids = array_map(fn (string $name) => $this->labels[CellText::key($name)] ?? null, $this->split($text));

        return in_array(null, $ids, true) ? null : array_values(array_filter($ids));
    }

    /**
     * @return list<string>
     */
    private function split(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/[,،;؛\n]+/u', $text) ?: []), fn (string $part) => $part !== ''));
    }
}
