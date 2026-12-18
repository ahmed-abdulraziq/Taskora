<?php

namespace App\Domain\Chat\Actions;

use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Enums\RoomVisibility;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\ConversationMember;
use App\Domain\Chat\Support\ChatAccess;
use App\Domain\Chat\Support\ChatFiles;
use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Companies\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rooms (T-411): creating them, their name and description, who is in
 * them and who moderates, joining and leaving, and archiving. Admins who
 * act on someone else's public room are written to the audit log (T-414).
 */
class ManageRooms
{
    public function __construct(
        private ChatAccess $access,
        private ChatRooms $rooms,
        private ChatFiles $files,
        private ChatBroadcast $broadcast,
    ) {}

    /**
     * @param  array{name: string, description?: string|null, visibility: string, member_ids?: array<int, int>}  $data
     */
    public function create(User $actor, array $data): Conversation
    {
        if (! $this->access->canCreateRoom($actor)) {
            throw new AuthorizationException(__('chat.errors.cannot_create_room'));
        }

        $people = array_values(array_unique([$actor->id, ...array_map('intval', $data['member_ids'] ?? [])]));
        $this->access->assertCanTalk($people, 'member_ids');

        return DB::transaction(function () use ($actor, $data, $people) {
            $room = Conversation::query()->create([
                'type' => ConversationType::Room,
                'name' => mb_substr(trim($data['name']), 0, 80),
                'description' => $data['description'] ?? null,
                'visibility' => RoomVisibility::from($data['visibility']),
                'created_by' => $actor->id,
            ]);

            foreach ($people as $id) {
                $this->rooms->join($room, $id, $id === $actor->id ? ChatRole::Moderator : ChatRole::Member);
            }

            return $room;
        });
    }

    /**
     * @param  array{name?: string, description?: string|null, visibility?: string}  $data
     */
    public function update(Conversation $room, User $actor, array $data): void
    {
        $this->authorizeManage($room, $actor);

        if ($room->source_type !== null && isset($data['name'])) {
            unset($data['name']);
        }

        $room->update(array_filter([
            'name' => isset($data['name']) ? mb_substr(trim($data['name']), 0, 80) : null,
            'description' => array_key_exists('description', $data) ? ($data['description'] ?? '') : null,
            'visibility' => isset($data['visibility']) && $room->source_type === null ? RoomVisibility::from($data['visibility']) : null,
        ], fn ($v) => $v !== null));

        $this->audit($room, $actor, 'chat.room_updated');
        $this->broadcast->changed($room, 'room');
    }

    /**
     * Adds people: room moderators to their room, or anyone in a group
     * chat (up to its size limit).
     *
     * @param  array<int, int>  $userIds
     */
    public function addMembers(Conversation $conversation, User $actor, array $userIds): void
    {
        $this->authorizeMembers($conversation, $actor);
        $people = array_values(array_unique([...$this->access->audience($conversation), ...array_map('intval', $userIds)]));

        if ($conversation->type === ConversationType::Group && count($people) > Conversation::MAX_GROUP) {
            throw ValidationException::withMessages(['user_ids' => __('chat.errors.group_too_big', ['max' => Conversation::MAX_GROUP])]);
        }

        $this->access->assertCanTalk($people);

        foreach ($userIds as $id) {
            $this->rooms->join($conversation, (int) $id);
        }

        $this->files->syncAccess($conversation);
        $this->broadcast->changed($conversation, 'members');
    }

    public function removeMember(Conversation $conversation, User $actor, int $userId): void
    {
        if ($userId !== $actor->id) {
            $this->authorizeMembers($conversation, $actor);
        }

        if ($conversation->source_type !== null || $conversation->type === ConversationType::Direct) {
            throw ValidationException::withMessages(['user_id' => __('chat.errors.cannot_leave')]);
        }

        $this->broadcast->changed($conversation, 'members');
        ConversationMember::query()->where('conversation_id', $conversation->id)->where('user_id', $userId)->delete();
        $this->files->syncAccess($conversation);

        if ($conversation->isRoom() && $userId !== $actor->id) {
            $this->audit($conversation, $actor, 'chat.member_removed', ['user_id' => $userId]);
        }
    }

    public function setRole(Conversation $room, User $actor, int $userId, ChatRole $role): void
    {
        $this->authorizeManage($room, $actor);

        $member = ConversationMember::query()->where('conversation_id', $room->id)->where('user_id', $userId)->first();

        if (! $member) {
            throw ValidationException::withMessages(['user_id' => __('chat.errors.not_in_chat')]);
        }

        $member->update(['role' => $role]);
        $this->broadcast->changed($room, 'members');
    }

    public function join(Conversation $room, User $actor): void
    {
        if (! $room->isPublicRoom() || $room->isArchived() || ! $this->access->canView($actor, $room)) {
            throw new AuthorizationException;
        }

        $this->rooms->join($room, $actor->id);
        $this->broadcast->changed($room, 'members');
    }

    public function archive(Conversation $room, User $actor, bool $archived): void
    {
        $this->authorizeManage($room, $actor);

        $room->update(['archived_at' => $archived ? now() : null]);
        $this->audit($room, $actor, $archived ? 'chat.room_archived' : 'chat.room_restored');
        $this->broadcast->changed($room, 'room');
    }

    private function authorizeManage(Conversation $room, User $actor): void
    {
        if (! $this->access->canManage($actor, $room)) {
            throw new AuthorizationException;
        }
    }

    private function authorizeMembers(Conversation $conversation, User $actor): void
    {
        $allowed = match ($conversation->type) {
            ConversationType::Group => $this->access->canPost($actor, $conversation),
            ConversationType::Room => $conversation->source_type === null && $this->access->canManage($actor, $conversation),
            ConversationType::Direct => false,
        };

        if (! $allowed) {
            throw new AuthorizationException;
        }
    }

    /**
     * Records moderation by someone who isn't the room's own moderator.
     *
     * @param  array<string, mixed>  $data
     */
    private function audit(Conversation $room, User $actor, string $action, array $data = []): void
    {
        $own = $room->created_by === $actor->id || $room->memberFor($actor)?->role === ChatRole::Moderator;

        if (! $own && $this->access->managesChat()) {
            AuditLog::record($actor, $action, $room, ['room' => $room->name, ...$data]);
        }
    }
}
