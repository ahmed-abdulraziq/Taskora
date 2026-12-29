<?php

namespace App\Domain\Companies\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone with the company's verified email domain asking to join it
 * (T-119). An Owner or Admin approves or rejects it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property string $status pending, approved or rejected
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class JoinRequest extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'user_id', 'status'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'decided_by' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
