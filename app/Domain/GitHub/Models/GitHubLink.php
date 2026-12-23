<?php

namespace App\Domain\GitHub\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\GitHub\Enums\LinkKind;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pull request or commit that names a task, such as "VTX-123: fix the
 * login page" (T-505). It shows in the task drawer.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property int $task_id
 * @property LinkKind $kind
 * @property string $repository
 * @property string $external_id
 * @property string $title
 * @property string $url
 * @property string|null $author
 * @property string $state open, draft, closed or merged; pushed for a commit
 * @property string|null $branch
 * @property CarbonImmutable $happened_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GitHubLink extends Model
{
    use BelongsToCompany;

    protected $table = 'github_links';

    protected $fillable = [
        'company_id', 'project_id', 'task_id', 'kind', 'repository', 'external_id',
        'title', 'url', 'author', 'state', 'branch', 'happened_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'task_id' => 'integer',
            'kind' => LinkKind::class,
            'happened_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * What the drawer shows.
     *
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'repository' => $this->repository,
            'number' => $this->kind === LinkKind::PullRequest ? (int) $this->external_id : null,
            'sha' => $this->kind === LinkKind::Commit ? substr($this->external_id, 0, 7) : null,
            'title' => $this->title,
            'url' => $this->url,
            'author' => $this->author,
            'state' => $this->state,
            'branch' => $this->branch,
            'happened_at' => $this->happened_at->toIso8601String(),
        ];
    }
}
