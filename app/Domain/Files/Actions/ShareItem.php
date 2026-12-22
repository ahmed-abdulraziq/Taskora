<?php

namespace App\Domain\Files\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Notifications\ItemShared;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FileLinks;
use App\Domain\Files\Support\FileLog;
use App\Domain\Files\Support\FileSettings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gives someone access to a folder or file by name (T-407, T-408):
 *
 * - a member, at any level;
 * - a Guest, to view or comment only;
 * - an outside email, to view or comment through a link, when the company
 *   allows sharing outside (FileSettings). An email that belongs to a
 *   member is shared with that member instead.
 *
 * Shares can end on a date, and can forbid downloads. Sharing again with
 * the same person changes their share.
 */
class ShareItem
{
    public function __construct(private FileAccess $access, private FileLog $log) {}

    /**
     * @param  array{user_id?: int|null, email?: string|null, level: string, expires_at?: string|null, allow_download?: bool|null, notify?: bool|null}  $data
     * @return array{grant: AccessGrant, link: string|null}
     */
    public function handle(Folder|File $item, User $actor, array $data): array
    {
        if ($item->trashed()) {
            throw ValidationException::withMessages(['item' => __('files.errors.in_trash')]);
        }

        $company = Company::query()->findOrFail($item->company_id);
        $level = AccessLevel::from($data['level']);
        $expires = ! empty($data['expires_at']) ? CarbonImmutable::parse($data['expires_at'])->endOfDay() : null;
        $membership = $this->memberFor($company, $data);

        if ($expires?->isPast()) {
            throw ValidationException::withMessages(['expires_at' => __('files.errors.expiry_past')]);
        }

        if ((! $membership || $membership->role === CompanyRole::Guest) && ! in_array($level, AccessLevel::forGuests(), true)) {
            throw ValidationException::withMessages(['level' => __('files.errors.guest_level')]);
        }

        $token = null;

        if ($membership) {
            if ($membership->user_id === $actor->id) {
                throw ValidationException::withMessages(['user_id' => __('files.errors.share_self')]);
            }

            $grant = AccessGrant::query()->on($item)->where('user_id', $membership->user_id)->first() ?? new AccessGrant([
                'company_id' => $item->company_id,
                'subject_type' => $item->getMorphClass(),
                'subject_id' => $item->id,
                'user_id' => $membership->user_id,
            ]);
        } else {
            if (! FileSettings::externalSharing($company)) {
                throw ValidationException::withMessages(['email' => __('files.errors.external_off')]);
            }

            $token = Str::random(48);
            $grant = new AccessGrant([
                'company_id' => $item->company_id,
                'subject_type' => $item->getMorphClass(),
                'subject_id' => $item->id,
                'email' => Str::lower((string) ($data['email'] ?? '')),
                'token_hash' => hash('sha256', $token),
            ]);
        }

        $grant->fill([
            'level' => $level,
            'expires_at' => $expires,
            'allow_download' => $data['allow_download'] ?? true,
            'granted_by' => $actor->id,
        ])->save();

        $this->access->flush();
        $this->log->record($actor, FileAction::Shared, $item, [
            'with' => $membership?->user->name ?? $grant->email,
            'level' => $level->value,
            'expires_at' => $expires?->toDateString(),
        ]);
        AuditLog::record($actor, 'files.shared', $item, [
            'name' => $item->name,
            'with' => $membership?->user->name ?? $grant->email,
            'level' => $level->value,
            'external' => $membership === null,
            'expires_at' => $expires?->toDateString(),
        ]);

        $link = $token ? FileLinks::shared($token) : FileLinks::item($company->slug, $item);

        if ($data['notify'] ?? true) {
            $notification = new ItemShared($item, $grant, $actor, $link);

            $membership
                ? $membership->user->notify($notification)
                : Notification::route('mail', $grant->email)->notify($notification->locale($company->locale));
        }

        return ['grant' => $grant, 'link' => $token ? $link : null];
    }

    public function revoke(AccessGrant $grant, User $actor): void
    {
        $item = $grant->subject;
        $grant->delete();
        $this->access->flush();

        if ($item instanceof Folder || $item instanceof File) {
            $with = $grant->user->name ?? $grant->email;
            $this->log->record($actor, FileAction::Unshared, $item, ['with' => $with]);
            AuditLog::record($actor, 'files.unshared', $item, ['name' => $item->name, 'with' => $with]);
        }
    }

    /**
     * @param  array{user_id?: int|null, email?: string|null}  $data
     */
    private function memberFor(Company $company, array $data): ?Membership
    {
        $query = Membership::query()->with('user')->where('company_id', $company->id)->where('status', 'active');

        if (! empty($data['user_id'])) {
            return (clone $query)->where('user_id', $data['user_id'])->first()
                ?? throw ValidationException::withMessages(['user_id' => __('companies.errors.unknown_member')]);
        }

        if (empty($data['email'])) {
            throw ValidationException::withMessages(['email' => __('files.errors.who')]);
        }

        return $query->whereHas('user', fn ($q) => $q->where('email', Str::lower((string) $data['email'])))->first();
    }
}
