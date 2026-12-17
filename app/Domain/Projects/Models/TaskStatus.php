<?php

namespace App\Domain\Projects\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Tasks\Enums\StatusCategory;
use App\Domain\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A column of a project's board: To do, In progress, Under review, Done,
 * or whatever the project adds. Its category is what the rest of the app
 * understands.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property string $name
 * @property string $color
 * @property StatusCategory $category
 * @property int $position
 * @property-read Project $project
 */
class TaskStatus extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'project_id', 'name', 'color', 'category', 'position'];

    /**
     * The statuses every new project starts with. Names are translation
     * keys, stored in the company's language when the project is made.
     *
     * @var list<array{key: string, color: string, category: StatusCategory}>
     */
    public const DEFAULTS = [
        ['key' => 'todo', 'color' => 'gray', 'category' => StatusCategory::Todo],
        ['key' => 'in_progress', 'color' => 'blue', 'category' => StatusCategory::InProgress],
        ['key' => 'review', 'color' => 'amber', 'category' => StatusCategory::Review],
        ['key' => 'done', 'color' => 'green', 'category' => StatusCategory::Done],
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'category' => StatusCategory::class,
            'position' => 'integer',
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
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'status_id');
    }
}
