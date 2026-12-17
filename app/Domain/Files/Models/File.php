<?php

namespace App\Domain\Files\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Files\Enums\FileType;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A file in the library. Its bytes are in its current version; older
 * versions stay until the file is deleted for good.
 *
 * @property int $id
 * @property int $company_id
 * @property int $folder_id
 * @property string $name
 * @property string|null $extension
 * @property string|null $mime_type
 * @property int $size
 * @property int|null $current_version_id
 * @property int|null $task_id
 * @property bool $restricted
 * @property int|null $uploaded_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Folder $folder
 * @property-read FileVersion|null $currentVersion
 * @property-read User|null $uploader
 * @property-read Task|null $task
 */
class File extends Model
{
    use BelongsToCompany, SoftDeletes;

    public const MORPH = 'file';

    /** Shown in the browser rather than downloaded: never HTML or SVG. */
    public const INLINE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf'];

    protected $fillable = [
        'company_id', 'folder_id', 'name', 'extension', 'mime_type', 'size',
        'current_version_id', 'task_id', 'restricted', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'folder_id' => 'integer',
            'size' => 'integer',
            'current_version_id' => 'integer',
            'task_id' => 'integer',
            'uploaded_by' => 'integer',
            'restricted' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class)->withTrashed();
    }

    /**
     * @return HasMany<FileVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(FileVersion::class)->orderByDesc('number');
    }

    /**
     * @return BelongsTo<FileVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(FileVersion::class, 'current_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function type(): FileType
    {
        return FileType::forExtension($this->extension);
    }

    public function previewable(): bool
    {
        return in_array($this->mime_type, self::INLINE_TYPES, true);
    }
}
