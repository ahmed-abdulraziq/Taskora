<?php

namespace App\Domain\GitHub\Actions;

use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\GitHub\Enums\LinkKind;
use App\Domain\GitHub\Models\GitHubConnection;
use App\Domain\GitHub\Models\GitHubLink;
use App\Domain\GitHub\Support\TaskReferences;
use App\Domain\Tasks\Actions\MoveTask;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What a company's GitHub sends (T-505), once its signature is checked
 * and with the company current: pushed commits and pull requests that
 * name a task are linked to it, and when a pull request is merged its
 * tasks move to the status the project picked, if it picked one.
 */
class HandleGitHubDelivery
{
    /** Commits read from one push. */
    public const COMMITS = 100;

    public function __construct(
        private TaskReferences $references,
        private ActivityLog $log,
        private MoveTask $move,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return int How many tasks it touched
     */
    public function handle(GitHubConnection $connection, string $event, array $payload): int
    {
        $repository = $this->text(data_get($payload, 'repository.full_name'), 200);

        $connection->forceFill([
            'last_delivery_at' => now(),
            'last_event' => Str::limit($event, 40, ''),
            'last_repository' => $repository !== '' ? $repository : $connection->last_repository,
        ])->save();

        if ($repository === '') {
            return 0;
        }

        return match ($event) {
            'push' => $this->push($repository, $payload),
            'pull_request' => $this->pullRequest($repository, $payload),
            default => 0,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function push(string $repository, array $payload): int
    {
        if (data_get($payload, 'deleted') === true) {
            return 0;
        }

        $ref = $this->text(data_get($payload, 'ref'), 255);
        $branch = str_starts_with($ref, 'refs/heads/') ? substr($ref, 11) : null;
        $commits = data_get($payload, 'commits');
        $touched = [];

        foreach (array_slice(is_array($commits) ? $commits : [], 0, self::COMMITS) as $commit) {
            $sha = $this->text(data_get($commit, 'id'), 64);
            $message = $this->text(data_get($commit, 'message'), 20000);

            if (! preg_match('/^[0-9a-f]{7,64}$/', $sha)) {
                continue;
            }

            foreach ($this->references->tasks([$message, $branch]) as $task) {
                $this->link($task, LinkKind::Commit, $repository, $sha, [
                    'title' => Str::limit(strtok($message, "\n") ?: $sha, 490),
                    'url' => $this->url(data_get($commit, 'url')),
                    'author' => $this->text(data_get($commit, 'author.username') ?? data_get($commit, 'author.name'), 100) ?: null,
                    'state' => 'pushed',
                    'branch' => $branch,
                    'happened_at' => $this->time(data_get($commit, 'timestamp')),
                ]);
                $touched[$task->id] = true;
            }
        }

        return count($touched);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function pullRequest(string $repository, array $payload): int
    {
        $pr = data_get($payload, 'pull_request');
        $number = (int) data_get($pr, 'number', data_get($payload, 'number'));

        if (! is_array($pr) || $number < 1) {
            return 0;
        }

        $title = $this->text(data_get($pr, 'title'), 500);
        $branch = $this->text(data_get($pr, 'head.ref'), 255);
        $merged = data_get($pr, 'merged') === true;
        $state = match (true) {
            $merged => 'merged',
            data_get($pr, 'state') === 'closed' => 'closed',
            data_get($pr, 'draft') === true => 'draft',
            default => 'open',
        };

        // The tasks it names now, and those it named before an edit.
        $tasks = $this->references->tasks([$title, $this->text(data_get($pr, 'body'), 20000), $branch]);
        $earlier = GitHubLink::query()
            ->where('kind', LinkKind::PullRequest)
            ->where('repository', $repository)
            ->where('external_id', (string) $number)
            ->whereNotIn('task_id', $tasks->modelKeys())
            ->with('task.project')
            ->get()
            ->map(fn (GitHubLink $link) => $link->task)
            ->filter();

        /** @var Collection<int, Task> $all */
        $all = $tasks->concat($earlier);

        foreach ($all as $task) {
            $link = $this->link($task, LinkKind::PullRequest, $repository, (string) $number, [
                'title' => Str::limit($title !== '' ? $title : '#'.$number, 490),
                'url' => $this->url(data_get($pr, 'html_url')),
                'author' => $this->text(data_get($pr, 'user.login'), 100) ?: null,
                'state' => $state,
                'branch' => $branch !== '' ? $branch : null,
                'happened_at' => $this->time(data_get($pr, $merged ? 'merged_at' : 'updated_at')),
            ]);

            if ($merged && data_get($payload, 'action') === 'closed') {
                $this->merged($task, $link);
            }
        }

        return $all->count();
    }

    /**
     * Saves the link; the first time, the task's activity says so.
     *
     * @param  array<string, mixed>  $values
     */
    private function link(Task $task, LinkKind $kind, string $repository, string $externalId, array $values): GitHubLink
    {
        $link = GitHubLink::query()->firstOrNew([
            'task_id' => $task->id,
            'kind' => $kind,
            'repository' => $repository,
            'external_id' => $externalId,
        ]);
        $new = ! $link->exists;
        $link->fill(['company_id' => $task->company_id, 'project_id' => $task->project_id, ...$values])->save();

        if ($new) {
            $this->log->via('github', fn () => $this->log->task($task, ActivityLog::GITHUB_LINKED, $this->about($link)));
        }

        return $link;
    }

    /**
     * A merged pull request: logged on the task, which moves to the
     * project's status for merged work, if it has one and isn't there.
     */
    private function merged(Task $task, GitHubLink $link): void
    {
        $this->log->via('github', function () use ($task, $link) {
            $this->log->task($task, ActivityLog::GITHUB_MERGED, $this->about($link));

            $status = $task->project->github_merge_status_id;

            if ($status === null || $task->status_id === $status) {
                return;
            }

            // A task goes to the end of the column; a subtask has no place on the board.
            if ($task->parent_id === null) {
                $this->move->handle($task, $status);
            } else {
                $task->forceFill(['status_id' => $status])->save();
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function about(GitHubLink $link): array
    {
        $shown = $link->present();

        return [
            'kind' => $shown['kind'],
            'repository' => $shown['repository'],
            'ref' => $shown['number'] !== null ? '#'.$shown['number'] : $shown['sha'],
            'link_title' => Str::limit($link->title, 200),
            'url' => $link->url,
        ];
    }

    private function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }

    /**
     * Only https links are kept: github.com, or the company's own GitHub
     * Enterprise server.
     */
    private function url(mixed $value): string
    {
        $url = $this->text($value, 500);

        return preg_match('#^https://[^\s/]+/#', $url) ? $url : '';
    }

    private function time(mixed $value): CarbonImmutable
    {
        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->utc() : CarbonImmutable::now();
        } catch (\Throwable) {
            return CarbonImmutable::now();
        }
    }
}
