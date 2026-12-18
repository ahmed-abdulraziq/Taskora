<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Who may organize which meeting, and who may see or change one (T-310):
 *
 * - Owners and Admins organize meetings with anyone.
 * - A Manager organizes meetings with their department (people in the
 *   departments they belong to or head, and their direct reports), and
 *   for the projects they work on.
 * - A Member organizes meetings for their projects, with that project's
 *   members.
 * - A Guest only attends.
 *
 * Anyone can also invite guests from outside by email. A meeting is seen
 * by its organizer, its attendees and Owners and Admins; it is changed by
 * its organizer and Owners and Admins.
 */
class MeetingAccess
{
    public function __construct(private CurrentCompany $current, private ProjectAccess $projects) {}

    public function managesAll(): bool
    {
        return $this->current->can(CompanyPermission::ManageMeetings);
    }

    /**
     * Whether the current member can organize meetings at all.
     */
    public function canOrganizeAny(): bool
    {
        $role = $this->current->membership()?->role;

        return $role !== null && $role !== CompanyRole::Guest;
    }

    /**
     * Throws a validation error naming what isn't allowed.
     *
     * @param  list<int>  $attendeeIds  members invited (not counting the organizer)
     */
    public function assertCanOrganize(User $organizer, ?Project $project, array $attendeeIds): void
    {
        $membership = $this->current->membership();

        if (! $membership || $membership->role === CompanyRole::Guest) {
            throw ValidationException::withMessages(['title' => __('meetings.errors.guests_attend_only')]);
        }

        if ($project && ! $this->projects->canView($organizer, $project)) {
            throw ValidationException::withMessages(['project_id' => __('meetings.errors.project_not_yours')]);
        }

        $active = Membership::query()
            ->where('company_id', $membership->company_id)
            ->where('status', MemberStatus::Active)
            ->whereIn('user_id', $attendeeIds)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($active) !== count(array_unique($attendeeIds))) {
            throw ValidationException::withMessages(['attendee_ids' => __('meetings.errors.not_a_member')]);
        }

        if ($this->managesAll()) {
            return;
        }

        $allowed = [];

        if ($project) {
            if (! $this->projects->canEdit($organizer, $project)) {
                throw ValidationException::withMessages(['project_id' => __('meetings.errors.project_not_yours')]);
            }

            $allowed = $project->members()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        }

        if ($membership->role === CompanyRole::Manager) {
            $allowed = [...$allowed, ...$this->departmentOf($organizer, $membership)];
        } elseif (! $project) {
            throw ValidationException::withMessages(['project_id' => __('meetings.errors.project_needed')]);
        }

        $outside = array_diff($attendeeIds, $allowed, [$organizer->id]);

        if ($outside !== []) {
            $names = User::query()->whereIn('id', $outside)->orderBy('name')->pluck('name')->implode('، ');

            throw ValidationException::withMessages(['attendee_ids' => __('meetings.errors.outside_your_people', ['names' => $names])]);
        }
    }

    public function canView(User $user, Meeting $meeting): bool
    {
        return $meeting->organizer_id === $user->id
            || $this->managesAll()
            || $meeting->attendees()->where('user_id', $user->id)->exists();
    }

    public function canEdit(User $user, Meeting $meeting): bool
    {
        if ($this->current->membership()?->role === CompanyRole::Guest) {
            return false;
        }

        return $meeting->organizer_id === $user->id || $this->managesAll();
    }

    /**
     * People in the departments a manager belongs to or heads, and their
     * direct reports.
     *
     * @return array<int, int>
     */
    private function departmentOf(User $manager, Membership $membership): array
    {
        $departments = Department::query()->where('head_user_id', $manager->id)->pluck('id')->all();

        if ($membership->department_id) {
            $departments[] = $membership->department_id;
        }

        return Membership::query()
            ->where('company_id', $membership->company_id)
            ->where('status', MemberStatus::Active)
            ->where(fn ($q) => $q->where('manager_id', $manager->id)
                ->when($departments !== [], fn ($q) => $q->orWhereIn('department_id', $departments)))
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }
}
