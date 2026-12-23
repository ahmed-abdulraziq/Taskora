<?php

namespace App\Domain\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A phone that takes push notifications (T-705), tied to the API token
 * the app signed in with.
 *
 * @property int $id
 * @property int $user_id
 * @property int $personal_access_token_id
 * @property string $token
 * @property string $platform
 */
class PushDevice extends Model
{
    protected $fillable = ['user_id', 'personal_access_token_id', 'token', 'platform'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
