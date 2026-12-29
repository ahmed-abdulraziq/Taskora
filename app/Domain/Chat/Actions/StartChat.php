<?php

namespace App\Domain\Chat\Actions;

use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Support\ChatAccess;
use App\Domain\Chat\Support\ChatRooms;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens a direct chat with one person, or starts a small group (T-410).
 * A direct chat between the same two people is always the same chat.
 */
class StartChat
{
    public function __construct(private ChatAccess $access, private ChatRooms $rooms) {}

    public function direct(User $actor, int $otherId): Conversation
    {
        if ($otherId === $actor->id) {
            throw ValidationException::withMessages(['user_ids' => __('chat.errors.not_yourself')]);
        }

        $this->access->assertCanTalk([$actor->id, $otherId]);
        $key = Conversation::directKey($actor->id, $otherId);

        return DB::transaction(function () use ($actor, $otherId, $key) {
            $conversation = Conversation::query()->firstOrCreate(
                ['direct_key' => $key],
                ['type' => ConversationType::Direct, 'created_by' => $actor->id],
            );

            $this->rooms->join($conversation, $actor->id);
            $this->rooms->join($conversation, $otherId);

            return $conversation;
        });
    }

    /**
     * @param  array<int, int>  $userIds  the others, not counting the actor
     */
    public function group(User $actor, array $userIds, ?string $name = null): Conversation
    {
        $people = array_values(array_unique([$actor->id, ...array_map('intval', $userIds)]));

        if (count($people) === 2) {
            return $this->direct($actor, $people[1]);
        }

        if (count($people) < 2) {
            throw ValidationException::withMessages(['user_ids' => __('chat.errors.pick_someone')]);
        }

        if (count($people) > Conversation::MAX_GROUP) {
            throw ValidationException::withMessages(['user_ids' => __('chat.errors.group_too_big', ['max' => Conversation::MAX_GROUP])]);
        }

        $this->access->assertCanTalk($people);

        return DB::transaction(function () use ($actor, $people, $name) {
            $conversation = Conversation::query()->create([
                'type' => ConversationType::Group,
                'name' => $name !== null && trim($name) !== '' ? mb_substr(trim($name), 0, 80) : null,
                'created_by' => $actor->id,
            ]);

            foreach ($people as $id) {
                $this->rooms->join($conversation, $id);
            }

            return $conversation;
        });
    }
}
