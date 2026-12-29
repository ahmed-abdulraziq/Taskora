<?php

namespace App\Domain\Files\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Files\Enums\StorageProvider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's own online storage. Files kept in it have the disk
 * "company:{id}". The credentials are encrypted and never leave the server.
 *
 * @property int $id
 * @property int $company_id
 * @property StorageProvider $provider
 * @property array<string, mixed>|null $credentials
 * @property array<string, mixed>|null $settings
 * @property string|null $account_name
 * @property string|null $account_id
 * @property bool $active
 * @property string|null $problem
 * @property CarbonImmutable|null $checked_at
 * @property CarbonImmutable|null $alerted_at
 * @property int|null $connected_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class StorageConnection extends Model
{
    use BelongsToCompany;

    public const DISK_PREFIX = 'company:';

    protected $fillable = ['company_id', 'provider', 'credentials', 'settings', 'account_name', 'account_id', 'connected_by'];

    protected $hidden = ['credentials'];

    protected $attributes = ['active' => false];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'connected_by' => 'integer',
            'provider' => StorageProvider::class,
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'active' => 'boolean',
            'checked_at' => 'immutable_datetime',
            'alerted_at' => 'immutable_datetime',
        ];
    }

    /**
     * What the file tables' disk column says for files kept here.
     */
    public function disk(): string
    {
        return self::DISK_PREFIX.$this->id;
    }

    public static function isCompanyDisk(string $disk): bool
    {
        return str_starts_with($disk, self::DISK_PREFIX);
    }

    /**
     * Where a company's new files go, or null for the platform's storage.
     */
    public static function activeFor(int $companyId): ?self
    {
        return self::withoutGlobalScopes()->where('company_id', $companyId)->where('active', true)->first();
    }

    public function setting(string $key): string
    {
        $value = $this->settings[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    public function credential(string $key): string
    {
        $value = $this->credentials[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
