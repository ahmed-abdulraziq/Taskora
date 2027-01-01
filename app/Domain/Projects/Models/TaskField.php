<?php

namespace App\Domain\Projects\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Projects\Enums\TaskFieldKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A field a project adds to its tasks. Its values are in each task's
 * field_values, by the field's id.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property string $name
 * @property TaskFieldKind $kind
 * @property list<string> $options
 * @property bool $on_list
 * @property int $position
 * @property-read Project $project
 */
class TaskField extends Model
{
    use BelongsToCompany;

    /** The most fields a project has. */
    public const MAX = 20;

    protected $fillable = ['company_id', 'project_id', 'name', 'kind', 'options', 'on_list', 'position'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'kind' => TaskFieldKind::class,
            'options' => 'array',
            'on_list' => 'boolean',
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
     * @return array{id: int, name: string, kind: string, options: list<string>, on_list: bool}
     */
    public function present(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'kind' => $this->kind->value, 'options' => $this->options, 'on_list' => $this->on_list];
    }
}
