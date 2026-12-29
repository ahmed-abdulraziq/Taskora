<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Membership;
use App\Domain\Files\Actions\FileLifecycle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes someone out of a company: removed by someone who outranks them, or
 * leaving by themselves. A company always keeps at least one Owner.
 * Their file shares end, and their My files go to their manager.
 */
class RemoveMember
{
    public function __construct(private FileLifecycle $files, private ChatRooms $chat) {}

    public function handle(Membership $member, Membership $actor): void
    {
        $leaving = $member->is($actor);

        if (! $leaving && ! $actor->role->outranks($member->role)) {
            throw ValidationException::withMessages(['member' => __('companies.errors.cannot_edit_member')]);
        }

        if ($member->role === CompanyRole::Owner && $member->company->ownerCount() <= 1) {
            throw ValidationException::withMessages(['member' => __('companies.errors.last_owner')]);
        }

        $this->files->memberLeaving($member);
        $this->chat->memberLeft($member->company_id, $member->user_id);

        DB::transaction(function () use ($member) {
            Membership::query()
                ->where('company_id', $member->company_id)
                ->where('manager_id', $member->user_id)
                ->update(['manager_id' => null]);

            $member->user->forceFill([
                'current_company_id' => $member->user->current_company_id === $member->company_id
                    ? null
                    : $member->user->current_company_id,
            ])->save();

            $member->delete();
        });

        AuditLog::record($actor->user_id, $leaving ? 'member.left' : 'member.removed', $member, [
            'member' => $member->user->name,
            'user_id' => $member->user_id,
            'role' => $member->role->value,
        ]);
    }
}
