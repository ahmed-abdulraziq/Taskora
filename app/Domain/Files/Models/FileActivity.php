<?php

namespace App\Domain\Files\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Files\Enums\FileAction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of the file access log (T-409). Written once and never changed
 * or deleted by the app: the model refuses updates and deletes.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $user_id
 * @property string|null $email
 * @property FileAction $action
 * @property string $subject_type
 * @property int $subject_id
 * @property int|null $folder_id
 * @property string|null $subject_name
 * @property array<string, mixed>|null $data
 * @property string|null $ip
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class FileActivity extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $fillable = ['company_id', 'user_id', 'email', 'action', 'subject_type', 'subject_id', 'folder_id', 'subject_name', 'data', 'ip'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'subject_id' => 'integer',
            'folder_id' => 'integer',
            'action' => FileAction::class,
            'data' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The file access log cannot be changed.'));
        static::deleting(fn () => throw new LogicException('The file access log cannot be deleted.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
