<?php

namespace App\Domain\Chat\Queries;

use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\ConversationMember;
use App\Domain\Chat\Models\Message;
use App\Domain\Chat\Models\MessageReaction;
use App\Domain\Chat\Support\ChatAccess;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Models\File;
use App\Domain\Files\Queries\FileBrowser;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chats and messages as the web app and the API show them (T-410 to
 * T-413). Only what the viewer may see: files they can open and task
 * cards for projects they can see.
 */
class ChatPresenter
{
    public const PAGE = 50;

    /** Task references in text, like VTX-124. */
    private const TASK_REF = '/\b([A-Z][A-Z0-9]{1,9})-(\d{1,7})\b/';

    public function __construct(
        private ChatAccess $access,
        private ProjectAccess $projects,
        private FileAccess $fileAccess,
        private FileBrowser $files,
        private CurrentCompany $current,
    ) {}

    /**
     * The viewer's chats, most recent first, with unread counts.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(User $user): array
    {
        $conversations = $this->access->listFor($user)
            ->with(['members.user'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        $ids = $conversations->pluck('id')->all();
        $unread = $this->unreadCounts($user, $ids);
        $last = Message::query()
            ->with('user')
            ->whereIn('id', Message::query()->selectRaw('max(id)')->whereIn('conversation_id', $ids === [] ? [0] : $ids)->whereNull('parent_id')->groupBy('conversation_id'))
            ->get()
            ->keyBy('conversation_id');

        return $conversations
            ->map(fn (Conversation $c) => [
                ...$this->summary($c, $user),
                'unread' => $unread[$c->id] ?? 0,
                'last_message' => ($m = $last->get($c->id)) ? [
                    'from' => $m->user?->name,
                    'mine' => $m->user_id === $user->id,
                    'text' => $m->body !== null ? mb_substr($m->body, 0, 120) : null,
                    'has_files' => $m->body === null,
                    'at' => $m->created_at->toIso8601String(),
                ] : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(Conversation $conversation, User $viewer): array
    {
        $others = $conversation->members
            ->filter(fn (ConversationMember $m) => $m->user_id !== $viewer->id)
            ->map(fn (ConversationMember $m) => $m->user)
            ->filter()
            ->values();

        $name = match ($conversation->type) {
            ConversationType::Direct => $others->first()->name ?? __('chat.just_you'),
            ConversationType::Group => $conversation->name ?: $others->pluck('name')->take(3)->join('، '),
            ConversationType::Room => (string) $conversation->name,
        };

        return [
            'id' => $conversation->id,
            'type' => $conversation->type->value,
            'name' => $name,
            'visibility' => $conversation->visibility?->value,
            'source' => $conversation->source_type?->value,
            'archived' => $conversation->isArchived(),
            'muted' => $conversation->memberFor($viewer)?->muted_at !== null,
            'people' => $others->take(3)->map(fn (User $u) => $this->person($u))->values()->all(),
            'direct_user_id' => $conversation->type === ConversationType::Direct ? $others->first()?->id : null,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
        ];
    }

    /**
     * One open chat: who is in it, what the viewer can do, pinned messages.
     *
     * @return array<string, mixed>
     */
    public function detail(Conversation $conversation, User $viewer): array
    {
        $conversation->loadMissing('members.user');
        $audience = $this->access->audience($conversation);
        $roles = $conversation->members->mapWithKeys(fn (ConversationMember $m) => [$m->user_id => $m->role]);
        $people = User::query()->whereIn('id', $audience)->orderBy('name')->get(['id', 'name', 'avatar_url']);

        return [
            ...$this->summary($conversation, $viewer),
            'description' => $conversation->description,
            'member_count' => count($audience),
            'members' => $people->take(200)->map(fn (User $u) => [
                ...$this->person($u),
                'moderator' => ($roles[$u->id] ?? null) === ChatRole::Moderator || $conversation->created_by === $u->id,
            ])->values()->all(),
            'joined' => $conversation->memberFor($viewer) !== null,
            'can' => [
                'post' => $this->access->canPost($viewer, $conversation),
                'manage' => $this->access->canManage($viewer, $conversation),
                'pin' => $this->access->canPin($viewer, $conversation),
                'add_people' => match ($conversation->type) {
                    ConversationType::Group => $this->access->canPost($viewer, $conversation),
                    ConversationType::Room => $conversation->source_type === null && $this->access->canManage($viewer, $conversation),
                    ConversationType::Direct => false,
                },
                'leave' => $conversation->type !== ConversationType::Direct && $conversation->source_type === null && $conversation->memberFor($viewer) !== null,
                'join' => $conversation->isPublicRoom() && $conversation->memberFor($viewer) === null && ! $conversation->isArchived(),
            ],
            'pinned' => $this->present(
                $conversation->messages()->whereNotNull('pinned_at')->orderByDesc('pinned_at')->limit(20)->get(),
                $viewer,
            ),
        ];
    }

    /**
     * A page of messages, newest last: the chat's top-level messages, or
     * one thread's replies.
     *
     * @return array{messages: array<int, array<string, mixed>>, has_more: bool}
     */
    public function messages(Conversation $conversation, User $viewer, ?int $before = null, ?int $threadId = null): array
    {
        $query = Message::query()->withTrashed()
            ->where('conversation_id', $conversation->id)
            ->when($threadId, fn (Builder $q) => $q->where('parent_id', $threadId), fn (Builder $q) => $q->whereNull('parent_id'))
            ->when($before, fn (Builder $q) => $q->where('id', '<', $before))
            ->orderByDesc('id')
            ->limit(self::PAGE + 1);

        $rows = $query->get();
        $hasMore = $rows->count() > self::PAGE;

        return [
            'messages' => $this->present($rows->take(self::PAGE)->reverse()->values(), $viewer),
            'has_more' => $hasMore,
        ];
    }

    /**
     * How far each of the others got in a chat, for the sent, delivered
     * and seen marks on the viewer's own messages. Someone who joined
     * later starts with everything marked as read (ChatRooms::join), so
     * joined_at tells which messages their marks count for. It is null for
     * people of a project or department who haven't opened chat yet.
     *
     * @return array<int, array{user_id: int, delivered_id: int, read_id: int, joined_at: string|null}>
     */
    public function receipts(Conversation $conversation, User $viewer): array
    {
        $people = Membership::query()
            ->where('company_id', $conversation->company_id)
            ->where('status', MemberStatus::Active)
            ->where('user_id', '!=', $viewer->id)
            ->whereIn('user_id', $this->access->audience($conversation))
            ->orderBy('user_id')
            ->pluck('user_id');
        $members = $conversation->members()->get()->keyBy('user_id');

        return $people->map(function ($id) use ($members) {
            $member = $members->get((int) $id);

            return [
                'user_id' => (int) $id,
                'delivered_id' => $member?->deliveredId() ?? 0,
                'read_id' => (int) $member?->last_read_message_id,
                'joined_at' => $member?->created_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, Message>  $messages
     * @return array<int, array<string, mixed>>
     */
    public function present(Collection $messages, User $viewer): array
    {
        /** @var EloquentCollection<int, Message> $messages */
        $messages = $messages instanceof EloquentCollection ? $messages : new EloquentCollection($messages->all());
        $messages->load(['user', 'reactions', 'files.uploader', 'files.currentVersion', 'files.folder', 'task.project']);
        $cards = $this->taskCards($messages, $viewer);

        return $messages->map(function (Message $m) use ($viewer, $cards) {
            $deleted = $m->trashed();

            return [
                'id' => $m->id,
                'conversation_id' => $m->conversation_id,
                'parent_id' => $m->parent_id,
                'user' => $m->user ? $this->person($m->user) : null,
                'mine' => $m->user_id === $viewer->id,
                'body' => $deleted ? null : $m->body,
                'deleted' => $deleted,
                'edited' => ! $deleted && $m->edited_at !== null,
                'mentions' => $deleted ? [] : $m->mentionIds(),
                'mentions_room' => ! $deleted && $m->mentions_room,
                'pinned' => ! $deleted && $m->pinned_at !== null,
                'reply_count' => $m->reply_count,
                'last_reply_at' => $m->last_reply_at?->toIso8601String(),
                'created_at' => $m->created_at->toIso8601String(),
                'reactions' => $deleted ? [] : $m->reactions
                    ->groupBy('emoji')
                    ->map(fn ($group, $emoji) => [
                        'emoji' => (string) $emoji,
                        'count' => $group->count(),
                        'mine' => $group->contains(fn (MessageReaction $r) => $r->user_id === $viewer->id),
                    ])
                    ->values()
                    ->all(),
                'files' => $deleted ? [] : $m->files
                    ->filter(fn (File $f) => $this->fileAccess->levelFor($viewer, $f) !== null)
                    ->map(fn (File $f) => $this->files->file($f, $viewer))
                    ->values()
                    ->all(),
                'tasks' => $deleted ? [] : array_values(array_filter(array_map(
                    fn (string $ref) => $cards[$ref] ?? null,
                    $this->refs((string) $m->body),
                ))),
                'task' => $m->task && $this->projects->canView($viewer, $m->task->project) ? ['id' => $m->task->id, 'ref' => $m->task->ref] : null,
            ];
        })->values()->all();
    }

    /**
     * Messages matching the words, only in chats the viewer is in (T-413).
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(User $viewer, string $q): array
    {
        $ids = $this->access->listFor($viewer)->pluck('id')->all();
        $words = array_filter(preg_split('/\s+/u', trim($q)) ?: []);

        if ($words === [] || $ids === []) {
            return [];
        }

        $query = Message::query()->with(['conversation.members.user', 'user'])->whereIn('conversation_id', $ids);

        foreach (array_slice($words, 0, 5) as $word) {
            $query->where('body', 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        return $query->orderByDesc('id')->limit(50)->get()
            ->map(fn (Message $m) => [
                'id' => $m->id,
                'conversation' => $this->summary($m->conversation, $viewer),
                'parent_id' => $m->parent_id,
                'user' => $m->user ? $this->person($m->user) : null,
                'body' => mb_substr((string) $m->body, 0, 300),
                'created_at' => $m->created_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * People the viewer can start a chat with or add to one.
     *
     * @return array<int, array{id: int, name: string, avatar_url: string|null}>
     */
    public function people(Company $company, User $viewer): array
    {
        $users = $company->users()
            ->wherePivot('status', MemberStatus::Active->value)
            ->where('users.id', '!=', $viewer->id)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.avatar_url']);

        $viewerIsGuest = $this->access->isGuest($viewer->id);
        $mine = $this->access->projectIds($viewer->id);

        // A Guest on either side needs a shared project: look up the
        // projects of everyone that applies to in one query.
        $guestPair = fn (User $u) => $viewerIsGuest || $u->getRelationValue('membership')?->role === CompanyRole::Guest;
        $theirs = $this->access->projectIdsOf($users->filter($guestPair)->map(fn (User $u) => $u->id)->values()->all());

        return $users
            ->filter(fn (User $u) => ! $guestPair($u) || array_intersect($mine, $theirs[$u->id] ?? []) !== [])
            ->map(fn (User $u) => $this->person($u))
            ->values()
            ->all();
    }

    /**
     * Unread top-level messages by others, per chat.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    public function unreadCounts(User $user, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('messages')
            ->where('messages.company_id', $this->current->id())
            ->leftJoin('conversation_members', function ($join) use ($user) {
                $join->on('conversation_members.conversation_id', '=', 'messages.conversation_id')
                    ->where('conversation_members.user_id', '=', $user->id);
            })
            ->whereIn('messages.conversation_id', $ids)
            ->whereNull('messages.parent_id')
            ->whereNull('messages.deleted_at')
            ->where(fn ($q) => $q->whereNull('messages.user_id')->orWhere('messages.user_id', '!=', $user->id))
            ->whereNotNull('conversation_members.id')
            ->whereRaw('messages.id > coalesce(conversation_members.last_read_message_id, 0)')
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id as id, count(*) as unread')
            ->pluck('unread', 'id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * The total unread for the sidebar badge.
     */
    public function totalUnread(User $user): int
    {
        return array_sum($this->unreadCounts($user, $this->access->listFor($user)->pluck('id')->all()));
    }

    /**
     * @return array<int, string>
     */
    private function refs(string $body): array
    {
        preg_match_all(self::TASK_REF, $body, $m);

        return array_values(array_unique($m[0]));
    }

    /**
     * Cards for task references the viewer may see, by reference.
     *
     * @param  EloquentCollection<int, Message>  $messages
     * @return array<string, array<string, mixed>>
     */
    private function taskCards(EloquentCollection $messages, User $viewer): array
    {
        $refs = $messages->flatMap(fn (Message $m) => $m->trashed() ? [] : $this->refs((string) $m->body))->unique()->take(50)->values();

        if ($refs->isEmpty()) {
            return [];
        }

        $byKey = $refs->groupBy(fn (string $ref) => explode('-', $ref)[0]);
        $projects = Project::query()->whereIn('key', $byKey->keys()->all())->get()->keyBy('key');
        $cards = [];

        foreach ($byKey as $key => $list) {
            $project = $projects->get($key);

            if (! $project || ! $this->projects->canView($viewer, $project)) {
                continue;
            }

            $numbers = $list->map(fn (string $ref) => (int) explode('-', $ref)[1])->all();

            foreach (Task::query()->with('status')->where('project_id', $project->id)->whereIn('number', $numbers)->get() as $task) {
                $ref = $project->key.'-'.$task->number;
                $cards[$ref] = [
                    'id' => $task->id,
                    'ref' => $ref,
                    'title' => $task->title,
                    'status' => $task->status->name,
                    'done' => $task->completed_at !== null,
                    'project' => ['key' => $project->key, 'name' => $project->name, 'color' => $project->color],
                ];
            }
        }

        return $cards;
    }

    /**
     * @return array{id: int, name: string, avatar_url: string|null}
     */
    private function person(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'avatar_url' => $user->avatar_url];
    }
}
