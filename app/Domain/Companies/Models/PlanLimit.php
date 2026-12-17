<?php

namespace App\Domain\Companies\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property int $max_members
 * @property int $max_projects
 * @property int $max_departments
 * @property int $max_storage_mb
 * @property int $max_file_size_mb
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PlanLimit extends Model
{
    /** The limits a company can have, and their column names. */
    public const LIMITS = ['max_members', 'max_projects', 'max_departments', 'max_storage_mb', 'max_file_size_mb'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public static function default(): self
    {
        return static::query()->where('is_default', true)->firstOrFail();
    }
}
