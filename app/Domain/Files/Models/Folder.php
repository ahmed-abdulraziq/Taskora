<?php

namespace App\Domain\Files\Models;

use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A folder in the company file library. Roots stand for the company, a
 * department, a project or one person ("My files"); plain folders sit
 * under them. Who gets in is decided by FileAccess.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $parent_id
 * @property FolderKind $kind
 * @property string $name
 * @property string $path Ids from the root down to this folder: /1/4/9/
 * @property int|null $department_id
 * @property int|null $project_id
 * @property int|null $owner_id
 * @property int|null $task_id
 * @property bool $restricted
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Folder|null $parent
 * @property-read Department|null $department
 * @property-read Project|null $project
 * @property-read User|null $owner
 * @property-read Task|null $task
 */
class Folder extends Model
{
    use BelongsToCompany, SoftDeletes;

    public const MORPH = 'folder';

    protected $fillable = [
        'company_id', 'parent_id', 'kind', 'name', 'path', 'department_id', 'project_id',
        'owner_id', 'task_id', 'restricted', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'parent_id' => 'integer',
            'department_id' => 'integer',
            'project_id' => 'integer',
            'owner_id' => 'integer',
            'task_id' => 'integer',
            'created_by' => 'integer',
            'kind' => FolderKind::class,
            'restricted' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'parent_id')->withTrashed();
    }

    /**
     * @return HasMany<Folder, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Folder::class, 'parent_id');
    }

    /**
     * @return HasMany<File, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(File::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * The ids from the root down to this folder.
     *
     * @return list<int>
     */
    public function ancestorIds(): array
    {
        return array_values(array_map('intval', array_filter(explode('/', $this->path))));
    }

    public function rootId(): int
    {
        return $this->ancestorIds()[0] ?? $this->id;
    }

    /**
     * This folder and everything below it.
     *
     * @param  Builder<Folder>  $query
     * @return Builder<Folder>
     */
    public function scopeSubtreeOf(Builder $query, Folder $folder): Builder
    {
        return $query->where('path', 'like', $folder->path.'%');
    }

    public function isInside(Folder $ancestor): bool
    {
        return str_starts_with($this->path, $ancestor->path);
    }

    /**
     * The id of the root this tree belongs to, filled after insert because
     * the path needs the new id.
     */
    protected static function booted(): void
    {
        static::created(function (Folder $folder) {
            $parentPath = $folder->parent_id
                ? (string) Folder::withTrashed()->whereKey($folder->parent_id)->value('path')
                : '/';

            $folder->path = $parentPath.$folder->id.'/';
            $folder->saveQuietly();
        });
    }
}
