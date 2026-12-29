<?php

namespace App\Domain\Chat\Actions;

use App\Domain\Chat\Models\ConversationMember;
use App\Domain\Companies\Support\CurrentCompany;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Marks everything waiting for someone as delivered. It runs whenever
 * their web page or app asks what is unread, so it holds for chats they
 * haven't opened.
 */
class MarkDelivered
{
    public function __construct(private CurrentCompany $current, private ChatBroadcast $broadcast) {}

    public function handle(User $user): void
    {
        $waiting = DB::table('conversation_members')
            ->join('messages', 'messages.conversation_id', '=', 'conversation_members.conversation_id')
            ->where('conversation_members.company_id', $this->current->id())
            ->where('conversation_members.user_id', $user->id)
            ->whereRaw('messages.id > coalesce(conversation_members.last_delivered_message_id, 0)')
            ->whereRaw('messages.id > coalesce(conversation_members.last_read_message_id, 0)')
            ->whereNull('messages.parent_id')
            ->groupBy('conversation_members.id')
            ->selectRaw('conversation_members.id as id, max(messages.id) as newest')
            ->pluck('newest', 'id');

        foreach ($waiting as $id => $newest) {
            // Two pages can ask at once: only the first one tells.
            $moved = ConversationMember::query()
                ->whereKey($id)
                ->whereRaw('coalesce(last_delivered_message_id, 0) < ?', [(int) $newest])
                ->update(['last_delivered_message_id' => (int) $newest]);

            if ($moved > 0) {
                $this->broadcast->receipts(ConversationMember::query()->findOrFail($id));
            }
        }
    }
}
