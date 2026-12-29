<?php

namespace App\Domain\Chat\Support;

use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Enums\RoomCreators;
use App\Domain\Chat\Enums\RoomSource;
use App\Domain\Chat\Enums\RoomVisibility;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who sees and writes where in chat (T-410 to T-414).
 *
 * - Direct and group chats, and private rooms: only the people in them.
 * - Public rooms: anyone in the company except Guests can read and join.
 * - Project and department rooms follow the project's members and the
 *   department's people, checked live, so someone taken off a project
 *   leaves its room at once.
 * - Guests only talk with people who share a project with them, and not at
 *   all when the company turns chat with Guests off.
 * - Admins with chat.manage moderate public rooms; nobody reads someone
 *   else's direct messages or private rooms from the app.
 */
class ChatAccess
{
    /**
     * Who is in what, per company and user. Bound per request (scoped) and
     * forgotten when a request starts, so one page asks each thing once.
     *
     * @var array<string, mixed>
     */
    private array $cache = [];

    public function __construct(private CurrentCompany $current, private ChatSettings $settings) {}

    public function flush(): void
    {
        $this->cache = [];
    }

    public function managesChat(): bool
    {
        return $this->current->can(CompanyPermission::ManageChat);
    }

    public function membership(int $userId): ?Membership
    {
        $key = $this->key('membership', $userId);

        if (array_key_exists($key, $this->cache)) {
            /** @var Membership|null */
            return $this->cache[$key];
        }

        return $this->cache[$key] = Membership::query()
            ->where('company_id', $this->current->id())
            ->where('user_id', $userId)
            ->where('status', MemberStatus::Active)
            ->first();
    }

    public function isGuest(int $userId): bool
    {
        return $this->membership($userId)?->role === CompanyRole::Guest;
    }

    /**
     * Open projects the user is a member of.
     *
     * @return array<int, int>
     */
    public function projectIds(int $userId): array
    {
        return $this->projectIdsOf([$userId])[$userId];
    }

    /**
     * Open projects each of these users is a member of, in one query.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array<int, int>>
     */
    public function projectIdsOf(array $userIds): array
    {
        $missing = array_values(array_filter($userIds, fn (int $id) => ! array_key_exists($this->key('projects', $id), $this->cache)));

        if ($missing !== []) {
            $rows = DB::table('project_user')
                ->join('projects', 'projects.id', '=', 'project_user.project_id')
                ->where('projects.company_id', $this->current->id())
                ->whereNull('projects.archived_at')
                ->whereIn('project_user.user_id', $missing)
                ->orderBy('projects.id')
                ->get(['project_user.user_id', 'projects.id']);

            $found = array_fill_keys($missing, []);

            foreach ($rows as $row) {
                $found[(int) $row->user_id][] = (int) $row->id;
            }

            foreach ($found as $id => $projects) {
                $this->cache[$this->key('projects', $id)] = $projects;
            }
        }

        $out = [];

        foreach ($userIds as $id) {
            /** @var array<int, int> $projects */
            $projects = $this->cache[$this->key('projects', $id)];
            $out[$id] = $projects;
        }

        return $out;
    }

    /**
     * The user's department and the ones they head.
     *
     * @return array<int, int>
     */
    public function departmentIds(int $userId): array
    {
        $key = $this->key('departments', $userId);

        if (isset($this->cache[$key])) {
            /** @var array<int, int> */
            return $this->cache[$key];
        }

        $ids = Department::query()->where('head_user_id', $userId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $own = $this->membership($userId)?->department_id;

        if ($own) {
            $ids[] = $own;
        }

        return $this->cache[$key] = array_values(array_unique($ids));
    }

    public function isMember(User $user, Conversation $conversation): bool
    {
        return $conversation->memberFor($user) !== null;
    }

    public function canView(User $user, Conversation $conversation): bool
    {
        if (! $this->membership($user->id) || $this->guestBlocked($user)) {
            return false;
        }

        return match (true) {
            $conversation->source_type === RoomSource::Project => in_array($conversation->source_id, $this->projectIds($user->id), true),
            $conversation->source_type === RoomSource::Department => in_array($conversation->source_id, $this->departmentIds($user->id), true),
            $conversation->isPublicRoom() => ! $this->isGuest($user->id) || $this->isMember($user, $conversation),
            default => $this->isMember($user, $conversation),
        };
    }

    public function canPost(User $user, Conversation $conversation): bool
    {
        return ! $conversation->isArchived() && $this->canView($user, $conversation);
    }

    /**
     * Rename, describe, add or remove people, name moderators and archive.
     */
    public function canManage(User $user, Conversation $conversation): bool
    {
        if (! $conversation->isRoom()) {
            return false;
        }

        if ($conversation->isPublicRoom() && $this->managesChat()) {
            return true;
        }

        if (! $this->canView($user, $conversation)) {
            return false;
        }

        // Project and department rooms follow their source; only admins
        // archive them.
        if ($conversation->source_type !== null) {
            return $this->managesChat();
        }

        return $conversation->created_by === $user->id
            || $conversation->memberFor($user)?->role === ChatRole::Moderator;
    }

    /**
     * Pin messages: anyone in a direct or group chat, room moderators.
     */
    public function canPin(User $user, Conversation $conversation): bool
    {
        return $conversation->isRoom() ? $this->canManage($user, $conversation) : $this->canPost($user, $conversation);
    }

    public function canCreateRoom(User $user): bool
    {
        $membership = $this->membership($user->id);

        if (! $membership || $membership->role === CompanyRole::Guest) {
            return false;
        }

        $company = $this->current->get();

        return ! $company
            || $this->settings->for($company)['room_creators'] === RoomCreators::Everyone
            || $membership->role->rank() >= CompanyRole::Manager->rank();
    }

    /**
     * Checks that everyone is an active member, that Guests are allowed to
     * chat, and that each Guest shares a project with everyone else.
     *
     * @param  array<int, int>  $userIds  everyone in the chat, the actor included
     */
    public function assertCanTalk(array $userIds, string $field = 'user_ids'): void
    {
        $company = $this->current->get();
        $guestsAllowed = ! $company || $this->settings->for($company)['guests'];

        foreach ($userIds as $id) {
            if (! $this->membership($id)) {
                throw ValidationException::withMessages([$field => __('chat.errors.not_a_member')]);
            }
        }

        foreach ($userIds as $id) {
            if (! $this->isGuest($id)) {
                continue;
            }

            if (! $guestsAllowed) {
                throw ValidationException::withMessages([$field => __('chat.errors.guests_off')]);
            }

            $theirProjects = $this->projectIds($id);

            foreach ($userIds as $other) {
                if ($other !== $id && array_intersect($theirProjects, $this->projectIds($other)) === []) {
                    throw ValidationException::withMessages([$field => __('chat.errors.guest_outside_projects')]);
                }
            }
        }
    }

    /**
     * The chats in the user's list: the ones they are in, plus their
     * project and department rooms.
     *
     * @return Builder<Conversation>
     */
    public function listFor(User $user): Builder
    {
        $projects = $this->projectIds($user->id);
        $departments = $this->departmentIds($user->id);

        return Conversation::query()->where(function (Builder $q) use ($user, $projects, $departments) {
            $q->where(fn (Builder $q) => $q->whereNull('source_type')->whereHas('members', fn (Builder $m) => $m->where('user_id', $user->id)))
                ->orWhere(fn (Builder $q) => $q->where('source_type', RoomSource::Project)->whereIn('source_id', $projects))
                ->orWhere(fn (Builder $q) => $q->where('source_type', RoomSource::Department)->whereIn('source_id', $departments));
        });
    }

    /**
     * Public rooms to browse and join.
     *
     * @return Builder<Conversation>
     */
    public function publicRooms(): Builder
    {
        return Conversation::query()
            ->where('type', ConversationType::Room)
            ->where('visibility', RoomVisibility::Public)
            ->whereNull('source_type');
    }

    /**
     * Ids of everyone a room reaches: its members, or for project and
     * department rooms, the people of the project or department.
     *
     * @return array<int, int>
     */
    public function audience(Conversation $conversation): array
    {
        $ids = match ($conversation->source_type) {
            RoomSource::Project => DB::table('project_user')->where('project_id', $conversation->source_id)->pluck('user_id')->all(),
            RoomSource::Department => Membership::query()
                ->where('company_id', $conversation->company_id)
                ->where('status', MemberStatus::Active)
                ->where('department_id', $conversation->source_id)
                ->pluck('user_id')
                ->merge(array_filter([Department::query()->whereKey($conversation->source_id)->value('head_user_id')]))
                ->all(),
            default => $conversation->members()->pluck('user_id')->all(),
        };

        return array_values(array_unique(array_map(fn ($id) => (int) $id, $ids)));
    }

    private function key(string $what, int $userId): string
    {
        return $what.':'.$this->current->id().':'.$userId;
    }

    private function guestBlocked(User $user): bool
    {
        if (! $this->isGuest($user->id)) {
            return false;
        }

        $company = $this->current->get();

        return $company !== null && ! $this->settings->for($company)['guests'];
    }

    public function project(Conversation $conversation): ?Project
    {
        return $conversation->source_type === RoomSource::Project
            ? Project::query()->find($conversation->source_id)
            : null;
    }
}
