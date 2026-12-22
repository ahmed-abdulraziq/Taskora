<?php

namespace App\Domain\Meetings\Queries;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Support\MeetingAccess;
use App\Domain\Meetings\Support\MeetingProviders;
use App\Domain\Meetings\Support\MeetingSchedule;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;

/**
 * What the meeting form needs, wherever it opens: the Meetings page, the
 * Calendar or a project's Timeline (T-301, T-310).
 */
class MeetingFormOptions
{
    public function __construct(
        private MeetingAccess $access,
        private MeetingProviders $providers,
        private MeetingSchedule $schedule,
        private ProjectAccess $projects,
    ) {}

    /**
     * @return array{canOrganize: bool, providers: list<string>, defaultProvider: string, timezone: string, projects: list<array<string, mixed>>, people: list<array<string, mixed>>}
     */
    public function for(Company $company, User $user): array
    {
        return [
            'canOrganize' => $this->access->canOrganizeAny(),
            'providers' => array_values(array_map(fn (MeetingProvider $p) => $p->value, $this->providers->available($company))),
            'defaultProvider' => $this->providers->default($company)->value,
            'timezone' => $this->schedule->timezone($company),
            'projects' => $this->projects($user),
            'people' => $this->people($company),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function projects(User $user): array
    {
        return array_values($this->projects->visibleProjects($user)
            ->whereNull('archived_at')
            ->with('members:id')
            ->orderBy('name')
            ->get(['id', 'name', 'key', 'color'])
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'key' => $p->key,
                'color' => $p->color,
                'member_ids' => $p->members->pluck('id')->all(),
            ])
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function people(Company $company): array
    {
        return array_values($company->users()
            ->wherePivot('status', MemberStatus::Active->value)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.email', 'users.avatar_url'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'avatar_url' => $u->avatar_url])
            ->all());
    }
}
