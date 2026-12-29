<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\SecurityEventType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Something that happened to an account (H10): a sign-in or a failed
 * one, a lockout, a password or two-factor change, a device token made or
 * signed out. People see their own in Settings > Security. Rows are kept
 * for taskora.security.events_days days.
 *
 * @property int $id
 * @property int|null $user_id
 * @property SecurityEventType $event
 * @property string|null $email
 * @property string|null $ip
 * @property string|null $user_agent
 * @property array<string, mixed>|null $data
 * @property CarbonImmutable|null $created_at
 */
class SecurityEvent extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'event', 'email', 'ip', 'user_agent', 'data'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'event' => SecurityEventType::class,
            'data' => 'array',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function record(SecurityEventType $event, ?User $user, array $data = [], ?string $email = null): self
    {
        $request = request();
        $agent = Str::limit((string) $request->userAgent(), 250, '');

        return self::query()->create([
            'user_id' => $user?->id,
            'event' => $event,
            'email' => $email !== null && $email !== '' ? Str::lower(Str::limit($email, 250, '')) : null,
            'ip' => $request->ip(),
            'user_agent' => $agent !== '' ? $agent : null,
            'data' => $data ?: null,
        ]);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays((int) config('taskora.security.events_days')));
    }
}
