<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A computer or phone people clock in on. It keeps a secret token, and
 * only the token's hash is here. One without a person is everyone's, such
 * as a tablet at the door.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $user_id
 * @property string $name
 * @property string $token_hash
 * @property CarbonImmutable|null $approved_at null while it waits
 * @property int|null $approved_by
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class AttendanceDevice extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_attendance_devices';

    protected $fillable = ['company_id', 'user_id', 'name', 'token_hash', 'approved_at', 'approved_by'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'approved_at' => 'immutable_datetime',
            'approved_by' => 'integer',
            'last_used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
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
