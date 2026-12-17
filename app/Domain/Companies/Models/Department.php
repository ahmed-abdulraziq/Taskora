<?php

namespace App\Domain\Companies\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int|null $parent_id
 * @property int|null $head_user_id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Department|null $parent
 * @property-read User|null $head
 */
#[UseFactory(DepartmentFactory::class)]
class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = ['company_id', 'parent_id', 'head_user_id', 'name'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'parent_id' => 'integer',
            'head_user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'parent_id');
    }

    /**
     * @return HasMany<Department, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Department::class, 'parent_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Whether $candidate is this department or one of its sub-departments,
     * so it can't become this department's parent.
     */
    public function isSelfOrDescendant(Department $candidate): bool
    {
        $node = $candidate;
        $seen = [];

        while ($node) {
            if ($node->id === $this->id) {
                return true;
            }

            if (isset($seen[$node->id])) {
                return true;
            }

            $seen[$node->id] = true;
            $node = $node->parent;
        }

        return false;
    }
}
