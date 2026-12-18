<?php

namespace App\Domain\Chat\Actions;

use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\ConversationMember;
use App\Domain\Chat\Models\Message;
use App\Domain\Chat\Notifications\ChatMessageNotification;
use App\Domain\Chat\Support\ChatAccess;
use App\Domain\Chat\Support\ChatFiles;
use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Files\Actions\UploadFile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends a message (T-410, T-412): in the chat or as a reply in a thread,
 * with @mentions, @room and files. People in a direct or group chat are
 * notified unless they muted it; people mentioned are notified even then.
 * Writing in a public room joins it.
 */
class SendMessage
{
    public function __construct(
        private ChatAccess $access,
        private ChatRooms $rooms,
        private ChatFiles $files,
        private UploadFile $upload,
        private ChatBroadcast $broadcast,
    ) {}

    /**
     * @param  array{body?: string|null, parent_id?: int|null, mentions?: array<int, int>, mention_room?: bool}  $data
     * @param  array<int, UploadedFile>  $uploads
     */
    public function handle(Conversation $conversation, User $actor, array $data, array $uploads = []): Message
    {
        if (! $this->access->canPost($actor, $conversation)) {
            throw new AuthorizationException(__('chat.errors.cannot_post'));
        }

        $body = trim((string) ($data['body'] ?? ''));

        if ($body === '' && $uploads === []) {
            throw ValidationException::withMessages(['body' => __('chat.errors.empty')]);
        }

        $parent = null;

        if (! empty($data['parent_id'])) {
            $parent = Message::query()->where('conversation_id', $conversation->id)->whereNull('parent_id')->find((int) $data['parent_id']);

            if (! $parent) {
                throw ValidationException::withMessages(['parent_id' => __('chat.errors.no_thread')]);
            }
        }

        $audience = $this->access->audience($conversation);
        $mentions = array_values(array_intersect(array_map('intval', $data['mentions'] ?? []), $audience));
        $mentions = array_values(array_diff($mentions, [$actor->id]));
        $mentionRoom = (bool) ($data['mention_room'] ?? false) && $conversation->type !== ConversationType::Direct;

        $message = DB::transaction(function () use ($conversation, $actor, $body, $parent, $mentions, $mentionRoom, $uploads) {
            $member = $this->rooms->join($conversation, $actor->id);

            $message = Message::query()->create([
                'conversation_id' => $conversation->id,
                'user_id' => $actor->id,
                'parent_id' => $parent?->id,
                'body' => $body === '' ? null : $body,
                'mentions' => $mentions === [] ? null : $mentions,
                'mentions_room' => $mentionRoom,
            ]);

            if ($uploads !== []) {
                $folder = $this->files->folder($conversation, $actor);
                $ids = [];

                foreach ($uploads as $file) {
                    $ids[] = $this->upload->handle($folder, $actor, $file)->id;
                }

                $message->files()->attach($ids);
            }

            $conversation->forceFill(['last_message_at' => now()])->saveQuietly();

            if ($parent) {
                $parent->forceFill(['reply_count' => $parent->reply_count + 1, 'last_reply_at' => now()])->saveQuietly();
            } else {
                $member->forceFill(['last_read_message_id' => $message->id])->save();
            }

            return $message;
        });

        $message->setRelation('conversation', $conversation)->setRelation('user', $actor);
        $this->notify($conversation, $message, $actor, $audience, $mentions, $mentionRoom);
        $this->broadcast->changed($conversation, 'message', $message);

        return $message;
    }

    /**
     * @param  array<int, int>  $audience
     * @param  array<int, int>  $mentions
     */
    private function notify(Conversation $conversation, Message $message, User $actor, array $audience, array $mentions, bool $mentionRoom): void
    {
        $others = array_values(array_diff($audience, [$actor->id]));
        $mentioned = $mentionRoom ? $others : $mentions;
        $direct = in_array($conversation->type, [ConversationType::Direct, ConversationType::Group], true) ? $others : [];

        $muted = ConversationMember::query()
            ->where('conversation_id', $conversation->id)
            ->whereNotNull('muted_at')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach (User::query()->whereIn('id', array_values(array_unique([...$mentioned, ...$direct])))->get() as $user) {
            if (in_array($user->id, $mentioned, true)) {
                $user->notify(new ChatMessageNotification($message, 'mention'));
            } elseif (! in_array($user->id, $muted, true)) {
                $user->notify(new ChatMessageNotification($message, 'direct'));
            }
        }
    }
}
