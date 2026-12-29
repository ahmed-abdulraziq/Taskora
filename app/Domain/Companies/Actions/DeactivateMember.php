<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Offboarding (T-120): a deactivated member is locked out at once (every
 * session and API token ends), and their open tasks go to someone the
 * admin picks. Their hours, comments and files stay, so reports don't
 * change. Reactivating lets them back in.
 */
class DeactivateMember
{
    public function __construct(private UsageLimits $limits, private ActivityLog $log) {}

    /**
     * @return int How many open tasks were handed over
     */
    public function deactivate(Membership $member, Membership $actor, ?int $handOverTo = null): int
    {
        $this->ensureCanManage($member, $actor);

        if ($member->role === CompanyRole::Owner && $member->company->ownerCount() <= 1) {
            throw ValidationException::withMessages(['member' => __('companies.errors.last_owner')]);
        }

        if ($member->status === MemberStatus::Deactivated) {
            return 0;
        }

        $heir = null;

        if ($handOverTo !== null) {
            $heir = $member->company->activeMembershipFor($member->user->newQuery()->findOrFail($handOverTo));

            if ($heir === null || $heir->user_id === $member->user_id || $heir->role === CompanyRole::Guest) {
                throw ValidationException::withMessages(['hand_over_to' => __('companies.errors.hand_over')]);
            }
        }

        $moved = app(CurrentCompany::class)->runAs($member->company, fn () => DB::transaction(function () use ($member, $actor, $heir) {
            $member->forceFill([
                'status' => MemberStatus::Deactivated,
                'deactivated_at' => now(),
                'deactivated_by' => $actor->user_id,
            ])->save();

            Membership::query()
                ->where('company_id', $member->company_id)
                ->where('manager_id', $member->user_id)
                ->update(['manager_id' => null]);

            return $this->handOver($member, $heir);
        }));

        // Locked out everywhere, at once.
        $member->user->tokens()->delete();
        DB::table('sessions')->where('user_id', $member->user_id)->delete();
        $member->user->forceFill(['remember_token' => Str::random(60)])->save();

        AuditLog::record($actor->user_id, 'member.deactivated', $member, [
            'member' => $member->user->name,
            'user_id' => $member->user_id,
            'tasks' => $moved,
            'heir' => $heir?->user->name ?? '—',
        ]);

        return $moved;
    }

    public function reactivate(Membership $member, Membership $actor): void
    {
        $this->ensureCanManage($member, $actor);

        if ($member->status === MemberStatus::Active) {
            return;
        }

        $this->limits->ensureCanAddMembers($member->company, 1);

        $member->forceFill(['status' => MemberStatus::Active, 'deactivated_at' => null, 'deactivated_by' => null])->save();

        AuditLog::record($actor->user_id, 'member.reactivated', $member, [
            'member' => $member->user->name,
            'user_id' => $member->user_id,
        ]);
    }

    private function ensureCanManage(Membership $member, Membership $actor): void
    {
        if ($member->is($actor) || ! $actor->role->outranks($member->role)) {
            throw ValidationException::withMessages(['member' => __('companies.errors.cannot_edit_member')]);
        }
    }

    /**
     * Gives the member's open tasks to the heir, or just takes the member
     * off them.
     */
    private function handOver(Membership $member, ?Membership $heir): int
    {
        $tasks = Task::query()
            ->whereNull('completed_at')
            ->whereHas('assignees', fn ($q) => $q->where('users.id', $member->user_id))
            ->with('assignees:id')
            ->get();

        foreach ($tasks as $task) {
            $task->assignees()->detach($member->user_id);
            $this->log->task($task, ActivityLog::TASK_UNASSIGNED, ['users' => [$member->user->name]]);

            if ($heir !== null && ! $task->assignees->contains('id', $heir->user_id)) {
                $task->assignees()->attach($heir->user_id);
                $this->log->task($task, ActivityLog::TASK_ASSIGNED, ['users' => [$heir->user->name]]);
            }
        }

        return $tasks->count();
    }
}
