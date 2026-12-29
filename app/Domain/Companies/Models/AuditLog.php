<?php

namespace App\Domain\Companies\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record of a sensitive change in a company, such as a role change, a
 * deleted project or a file shared outside the company. Owners and Admins
 * read them on the audit log page (H10).
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $user_id
 * @property string $action
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property array<string, mixed>|null $data
 * @property string|null $ip
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class AuditLog extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $fillable = ['company_id', 'user_id', 'action', 'subject_type', 'subject_id', 'data', 'ip'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'subject_id' => 'integer',
            'data' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  User|int|null  $user  who did it, or their id
     * @param  array<string, mixed>  $data
     */
    public static function record(User|int|null $user, string $action, ?Model $subject = null, array $data = []): self
    {
        return self::query()->create([
            'user_id' => $user instanceof User ? $user->id : $user,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'data' => $data ?: null,
            // Queued jobs and commands have no visitor.
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]);
    }
}
