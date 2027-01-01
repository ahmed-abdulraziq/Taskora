<?php

namespace App\Domain\Platform\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One action taken in the platform admin panel (T-605). Not company data:
 * it outlives the companies and people it's about.
 *
 * @property int $id
 * @property int|null $admin_id
 * @property string $action
 * @property string|null $subject_type company, user, or something on the marketplace
 * @property int|null $subject_id
 * @property array<string, mixed>|null $data
 * @property string|null $ip
 * @property Carbon $created_at
 * @property-read User|null $admin
 */
class PlatformAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function record(?User $admin, string $action, ?Model $subject = null, array $data = []): self
    {
        return self::query()->create([
            'admin_id' => $admin?->id,
            'action' => $action,
            'subject_type' => $subject ? strtolower(class_basename($subject)) : null,
            'subject_id' => $subject?->getKey(),
            'data' => $data ?: null,
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]);
    }
}
