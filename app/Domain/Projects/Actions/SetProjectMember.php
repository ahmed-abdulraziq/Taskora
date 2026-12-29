<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Chat\Enums\RoomSource;
use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Membership;
use App\Domain\Files\Actions\FileLifecycle;
use App\Domain\Projects\Models\Project;
use Illuminate\Validation\ValidationException;

/**
 * Adds a company member to a project, or changes their project role.
 * Guests can only be Viewers, and a project always keeps one Lead.
 */
class SetProjectMember
{
    public function __construct(private FileLifecycle $files, private ChatRooms $chat, private ActivityLog $log) {}

    public function handle(Project $project, int $userId, ProjectRole $role): void
    {
        $membership = Membership::query()
            ->where('company_id', $project->company_id)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            throw ValidationException::withMessages(['user_id' => __('companies.errors.unknown_member')]);
        }

        if ($membership->role === CompanyRole::Guest && $role !== ProjectRole::Viewer) {
            throw ValidationException::withMessages(['role' => __('projects.errors.guest_viewer_only')]);
        }

        $current = $project->roleOf($membership->user);

        if ($current === ProjectRole::Lead && $role !== ProjectRole::Lead && $this->leadCount($project) <= 1) {
            throw ValidationException::withMessages(['role' => __('projects.errors.last_lead')]);
        }

        if ($current === $role) {
            return;
        }

        $current
            ? $project->members()->updateExistingPivot($userId, ['role' => $role->value])
            : $project->members()->attach($userId, ['role' => $role->value]);

        $this->log->project($project, $current ? ActivityLog::MEMBER_ROLE : ActivityLog::MEMBER_ADDED, [
            'name' => $membership->user->name,
            'role' => $role->value,
        ]);
    }

    public function remove(Project $project, int $userId): void
    {
        $user = $project->members()->where('users.id', $userId)->first();

        if (! $user) {
            return;
        }

        if ($user->getRelationValue('membership')->role === ProjectRole::Lead && $this->leadCount($project) <= 1) {
            throw ValidationException::withMessages(['user_id' => __('projects.errors.last_lead')]);
        }

        $project->members()->detach($userId);
        $this->chat->leftSource(RoomSource::Project, $project->id, $userId);
        $this->log->project($project, ActivityLog::MEMBER_REMOVED, ['name' => $user->name]);

        // A Guest's shares inside the project end with their place in it.
        $isGuest = Membership::query()
            ->where('company_id', $project->company_id)
            ->where('user_id', $userId)
            ->where('role', CompanyRole::Guest)
            ->exists();

        if ($isGuest) {
            $this->files->guestLeftProject($project, $userId);
        }
    }

    private function leadCount(Project $project): int
    {
        return $project->members()->wherePivot('role', ProjectRole::Lead->value)->count();
    }
}
