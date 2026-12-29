<?php

namespace App\Domain\Chat\Support;

use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Enums\RoomSource;
use App\Domain\Chat\Enums\RoomVisibility;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\ConversationMember;
use App\Domain\Companies\Models\Department;
use App\Domain\Projects\Models\Project;
use App\Models\User;

/**
 * Project and department rooms (T-411), and putting people in chats.
 * Each open project and each department gets a room the first time
 * someone in it opens chat; whether they belong is checked live by
 * ChatAccess, and their row here only keeps what they have read.
 */
class ChatRooms
{
    public function __construct(private ChatAccess $access) {}

    public function forProject(Project $project): Conversation
    {
        return $this->auto(RoomSource::Project, $project->id, $project->name);
    }

    public function forDepartment(Department $department): Conversation
    {
        return $this->auto(RoomSource::Department, $department->id, $department->name);
    }

    /**
     * Makes sure the user's project and department rooms exist and that
     * they have a row in each, and drops rows of rooms they left.
     */
    public function syncFor(User $user): void
    {
        $projects = Project::query()->whereIn('id', $this->access->projectIds($user->id))->get(['id', 'name']);
        $departments = Department::query()->whereIn('id', $this->access->departmentIds($user->id))->get(['id', 'name']);

        // The rooms and the user's rows in them come in two queries; only
        // what is missing gets made.
        $rooms = Conversation::query()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('source_type', RoomSource::Project)->whereIn('source_id', $projects->modelKeys()))
                ->orWhere(fn ($q) => $q->where('source_type', RoomSource::Department)->whereIn('source_id', $departments->modelKeys())))
            ->get()
            ->keyBy(fn (Conversation $room) => $room->source_type?->value.':'.$room->source_id);

        $joined = ConversationMember::query()
            ->where('user_id', $user->id)
            ->whereIn('conversation_id', $rooms->modelKeys())
            ->pluck('conversation_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $sources = [
            ...$projects->map(fn (Project $p) => [RoomSource::Project, $p->id, $p->name]),
            ...$departments->map(fn (Department $d) => [RoomSource::Department, $d->id, $d->name]),
        ];

        foreach ($sources as [$source, $id, $name]) {
            $room = $this->auto($source, $id, $name, $rooms->get($source->value.':'.$id));

            if (! in_array($room->id, $joined, true)) {
                $this->join($room, $user->id);
            }
        }

        ConversationMember::query()
            ->where('user_id', $user->id)
            ->whereHas('conversation', fn ($q) => $q->where(function ($q) use ($user) {
                $q->where(fn ($q) => $q->where('source_type', RoomSource::Project)->whereNotIn('source_id', $this->access->projectIds($user->id)))
                    ->orWhere(fn ($q) => $q->where('source_type', RoomSource::Department)->whereNotIn('source_id', $this->access->departmentIds($user->id)));
            }))
            ->delete();
    }

    /**
     * Adds someone to a chat. They start with everything already sent
     * marked as read, so joining doesn't flood them with unread messages.
     */
    public function join(Conversation $conversation, int $userId, ChatRole $role = ChatRole::Member): ConversationMember
    {
        $member = ConversationMember::query()->firstOrCreate(
            ['conversation_id' => $conversation->id, 'user_id' => $userId],
            fn () => [
                'company_id' => $conversation->company_id,
                'role' => $role,
                'last_read_message_id' => $conversation->messages()->withTrashed()->max('id'),
            ],
        );

        if ($member->role !== $role && $role === ChatRole::Moderator) {
            $member->update(['role' => $role]);
        }

        return $member;
    }

    /**
     * Takes someone out of every chat of a company when they leave it
     * (T-120, T-414). Their messages stay.
     */
    public function memberLeft(int $companyId, int $userId): void
    {
        ConversationMember::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->delete();
    }

    /**
     * Someone taken off a project leaves its room at once (T-411).
     */
    public function leftSource(RoomSource $source, int $sourceId, int $userId): void
    {
        ConversationMember::query()
            ->where('user_id', $userId)
            ->whereHas('conversation', fn ($q) => $q->where('source_type', $source)->where('source_id', $sourceId))
            ->delete();
    }

    /**
     * @param  Conversation|null  $room  the room, when already loaded
     */
    private function auto(RoomSource $source, int $id, string $name, ?Conversation $room = null): Conversation
    {
        $name = mb_substr($name, 0, 80);

        $room ??= Conversation::query()->firstOrCreate(
            ['source_type' => $source, 'source_id' => $id],
            ['type' => ConversationType::Room, 'visibility' => RoomVisibility::Private, 'name' => $name],
        );

        // Keep the name in step with the project or department.
        if ($room->name !== $name) {
            $room->update(['name' => $name]);
        }

        return $room;
    }
}
