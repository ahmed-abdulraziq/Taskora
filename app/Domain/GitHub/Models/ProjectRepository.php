<?php

namespace App\Domain\GitHub\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Projects\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A GitHub repository linked to a project: everything the company's
 * webhook sends about it shows on the project's GitHub tab, and the
 * project's members are notified.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property string $repository
 * @property string $repository_key
 * @property int|null $github_id
 * @property CarbonImmutable|null $last_delivery_at
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Project $project
 */
class ProjectRepository extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'project_id', 'repository', 'repository_key', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'github_id' => 'integer',
            'last_delivery_at' => 'immutable_datetime',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
