<?php

namespace App\Domain\Projects\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * A project's shape, kept to start new ones from: its look, statuses,
 * labels, milestones and tasks, with days counted from its start.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property array<string, mixed> $content
 * @property int $tasks_count
 * @property int|null $created_by
 */
class ProjectTemplate extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'content', 'tasks_count', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'content' => 'array',
            'tasks_count' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * What a list of templates shows.
     *
     * @return array{id: int, name: string, tasks_count: int, icon: string, color: string}
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'tasks_count' => $this->tasks_count,
            'icon' => (string) ($this->content['icon'] ?? 'folder'),
            'color' => (string) ($this->content['color'] ?? 'blue'),
        ];
    }
}
