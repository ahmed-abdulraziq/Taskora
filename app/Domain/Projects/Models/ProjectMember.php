<?php

namespace App\Domain\Projects\Models;

use App\Domain\Companies\Enums\ProjectRole;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * One user's place in one project. Stored in project_user.
 *
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property ProjectRole $role
 * @property int|null $agreement_id the marketplace agreement a freelancer works here under
 */
class ProjectMember extends Pivot
{
    protected $table = 'project_user';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'user_id' => 'integer',
            'role' => ProjectRole::class,
            'agreement_id' => 'integer',
        ];
    }
}
