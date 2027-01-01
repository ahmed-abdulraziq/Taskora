<?php

namespace App\Domain\Handbook\Models;

use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Handbook\Enums\PageKind;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A page of the company's handbook, or an announcement.
 *
 * @property int $id
 * @property int $company_id
 * @property PageKind $kind
 * @property string $title
 * @property string $body
 * @property string|null $section
 * @property bool $pinned
 * @property bool $confirm
 * @property bool $one_department
 * @property int|null $department_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Department|null $department
 * @property-read User|null $author
 */
class CompanyPage extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'kind', 'title', 'body', 'section', 'pinned', 'confirm', 'one_department', 'department_id', 'created_by', 'published_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'kind' => PageKind::class,
            'pinned' => 'boolean',
            'confirm' => 'boolean',
            'one_department' => 'boolean',
            'department_id' => 'integer',
            'created_by' => 'integer',
            'published_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<CompanyPageRead, $this>
     */
    public function reads(): HasMany
    {
        return $this->hasMany(CompanyPageRead::class);
    }
}
