<?php

namespace App\Domain\Chat\Actions;

use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\Message;
use App\Domain\Chat\Models\MessageReaction;
use App\Domain\Chat\Support\ChatAccess;
use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Everything done to a message after it's sent (T-410, T-412, T-414):
 * edit and delete your own, react, pin, turn it into a task, mark a chat
 * as read and mute it. Moderators and Admins remove messages from public
 * rooms; that is written to the audit log.
 */
class ManageMessages
{
    public function __construct(
        private ChatAccess $access,
        private ChatRooms $rooms,
        private ChatBroadcast $broadcast,
        private ProjectAccess $projects,
        private CreateTask $createTask,
    ) {}

    public function edit(Message $message, User $actor, string $body): void
    {
        if ($message->user_id !== $actor->id || $message->trashed() || ! $this->access->canPost($actor, $message->conversation)) {
            throw new AuthorizationException;
        }

        $body = trim($body);

        if ($body === '' && $message->files()->doesntExist()) {
            throw ValidationException::withMessages(['body' => __('chat.errors.empty')]);
        }

        $message->update(['body' => $body === '' ? null : $body, 'edited_at' => now()]);
        $this->broadcast->changed($message->conversation, 'message', $message);
    }

    public function delete(Message $message, User $actor): void
    {
        $conversation = $message->conversation;
        $own = $message->user_id === $actor->id && $this->access->canView($actor, $conversation);
        $moderating = ! $own && $conversation->isRoom() && $this->access->canManage($actor, $conversation);

        if (! $own && ! $moderating) {
            throw new AuthorizationException;
        }

        $message->delete();

        if ($message->parent_id) {
            Message::query()->whereKey($message->parent_id)->where('reply_count', '>', 0)->decrement('reply_count');
        }

        if ($moderating) {
            AuditLog::record($actor, 'chat.message_removed', $message, [
                'room' => $conversation->name,
                'author_id' => $message->user_id,
                'excerpt' => Str::limit((string) $message->body, 200),
            ]);
        }

        $this->broadcast->changed($conversation, 'message', $message);
    }

    public function react(Message $message, User $actor, string $emoji): void
    {
        if (! in_array($emoji, MessageReaction::EMOJIS, true)) {
            throw ValidationException::withMessages(['emoji' => __('chat.errors.unknown_reaction')]);
        }

        if ($message->trashed() || ! $this->access->canPost($actor, $message->conversation)) {
            throw new AuthorizationException;
        }

        $existing = MessageReaction::query()->where('message_id', $message->id)->where('user_id', $actor->id)->where('emoji', $emoji)->first();

        $existing
            ? $existing->delete()
            : MessageReaction::query()->create(['message_id' => $message->id, 'user_id' => $actor->id, 'emoji' => $emoji]);

        $this->broadcast->changed($message->conversation, 'message', $message);
    }

    public function pin(Message $message, User $actor, bool $pinned): void
    {
        if ($message->trashed() || ! $this->access->canPin($actor, $message->conversation)) {
            throw new AuthorizationException;
        }

        $message->update(['pinned_at' => $pinned ? now() : null, 'pinned_by' => $pinned ? $actor->id : null]);
        $this->broadcast->changed($message->conversation, 'message', $message);
    }

    /**
     * Turns a message into a task in a project the person can edit, and
     * links the two.
     *
     * @param  array{project_id: int, title?: string|null, assignee_id?: int|null, due_on?: string|null}  $data
     */
    public function toTask(Message $message, User $actor, array $data): Task
    {
        if ($message->trashed() || ! $this->access->canView($actor, $message->conversation)) {
            throw new AuthorizationException;
        }

        $project = Project::query()->find($data['project_id']);

        if (! $project || ! $this->projects->canEdit($actor, $project)) {
            throw ValidationException::withMessages(['project_id' => __('chat.errors.project_not_yours')]);
        }

        $body = (string) $message->body;
        $title = trim((string) ($data['title'] ?? '')) ?: Str::limit(Str::before($body, "\n") ?: __('chat.task_from_message'), 200, '…');

        $task = $this->createTask->handle($project, $actor, array_filter([
            'title' => $title,
            'description' => $body !== '' ? $body."\n\n".__('chat.task_source', ['name' => $message->user->name ?? __('chat.someone')]) : null,
            'assignee_ids' => ! empty($data['assignee_id']) ? [(int) $data['assignee_id']] : null,
            'due_on' => $data['due_on'] ?? null,
        ], fn ($v) => $v !== null));

        $message->update(['task_id' => $task->id]);
        $this->broadcast->changed($message->conversation, 'message', $message);

        return $task;
    }

    public function markRead(Conversation $conversation, User $actor, ?int $messageId = null): void
    {
        if (! $this->access->canView($actor, $conversation)) {
            throw new AuthorizationException;
        }

        // Never past the last message, or the ones to come would count as read.
        $latest = (int) $conversation->messages()->withTrashed()
            ->when($messageId, fn ($q) => $q->where('id', '<=', $messageId))
            ->max('id');
        $member = $this->rooms->join($conversation, $actor->id);

        if ($latest > (int) $member->last_read_message_id) {
            $member->update(['last_read_message_id' => $latest]);
            $this->broadcast->receipts($member);
        }

        DB::table('notifications')
            ->where('notifiable_type', $actor->getMorphClass())
            ->where('notifiable_id', $actor->id)
            ->whereNull('read_at')
            ->where('data->conversation_id', $conversation->id)
            ->update(['read_at' => now()]);
    }

    public function mute(Conversation $conversation, User $actor, bool $muted): void
    {
        if (! $this->access->canView($actor, $conversation)) {
            throw new AuthorizationException;
        }

        $this->rooms->join($conversation, $actor->id)->update(['muted_at' => $muted ? now() : null]);
    }
}
