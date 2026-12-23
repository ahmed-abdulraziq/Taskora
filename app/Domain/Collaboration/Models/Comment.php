<?php

namespace App\Domain\Collaboration\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Files\Models\File;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A comment on a task, or on the project when it has no task (T-401).
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property int|null $task_id
 * @property int|null $user_id
 * @property string $body
 * @property bool $internal hidden from Guests (T-508)
 * @property CarbonImmutable|null $edited_at
 * @property CarbonImmutable|null $created_at
 * @property-read Project $project
 * @property-read Task|null $task
 * @property-read User|null $author
 */
class Comment extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'project_id', 'task_id', 'user_id', 'body', 'internal', 'edited_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'task_id' => 'integer',
            'user_id' => 'integer',
            'internal' => 'boolean',
            'edited_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function mentions(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'comment_mentions');
    }

    /**
     * @return BelongsToMany<File, $this>
     */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'comment_files');
    }
}
