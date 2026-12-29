<?php

namespace App\Domain\Files\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $file_id
 * @property int $number
 * @property string $disk
 * @property string $path
 * @property int $size
 * @property string|null $mime_type
 * @property int|null $copy_of_id
 * @property int|null $uploaded_by
 * @property CarbonImmutable|null $created_at
 * @property-read File $file
 * @property-read User|null $uploader
 */
class FileVersion extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $fillable = ['company_id', 'file_id', 'number', 'disk', 'path', 'size', 'mime_type', 'copy_of_id', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'file_id' => 'integer',
            'number' => 'integer',
            'size' => 'integer',
            'copy_of_id' => 'integer',
            'uploaded_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<File, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
