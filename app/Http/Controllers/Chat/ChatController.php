<?php

namespace App\Http\Controllers\Chat;

use App\Domain\Chat\Actions\ManageMessages;
use App\Domain\Chat\Actions\ManageRooms;
use App\Domain\Chat\Actions\StartChat;
use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Chat\Enums\RoomCreators;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\MessageReaction;
use App\Domain\Chat\Queries\ChatPresenter;
use App\Domain\Chat\Support\ChatAccess;
use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Chat\Support\ChatSettings;
use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\ChatRules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Chat page (T-410 to T-414): the list of chats, the open chat with
 * its thread, starting chats and rooms, and the room's settings. All the
 * rules live in the Actions and ChatAccess.
 */
class ChatController extends Controller
{
    /**
     * Resolved per call: the router keeps controllers between requests
     * (tests, Octane), and ChatAccess caches who is in what.
     */
    private function access(): ChatAccess
    {
        return app(ChatAccess::class);
    }

    public function index(Request $request, Company $company, ChatPresenter $presenter, ChatRooms $rooms, ManageMessages $messages, ChatSettings $settings, ProjectAccess $projects): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'c' => ['nullable', 'integer'],
            'thread' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'browse' => ['nullable', 'boolean'],
        ]);

        $rooms->syncFor($user);
        $active = null;

        if (! empty($filters['c'])) {
            $conversation = Conversation::query()->find((int) $filters['c']);

            if ($conversation && $this->access()->canView($user, $conversation)) {
                // A tab in the background keeps up too, but nobody is looking;
                // and the bell reloads this page without its messages.
                $only = $request->header('X-Inertia-Partial-Data');
                $seen = ! $request->hasHeader('X-Chat-Unseen')
                    && ($only === null || in_array('active', explode(',', $only), true));

                if ($seen && ($conversation->memberFor($user) || $conversation->source_type !== null)) {
                    $messages->markRead($conversation, $user);
                }

                $page = $presenter->messages($conversation, $user);
                $thread = ! empty($filters['thread'])
                    ? $conversation->messages()->whereNull('parent_id')->find((int) $filters['thread'])
                    : null;

                $active = [
                    ...$presenter->detail($conversation->fresh(['members.user']) ?? $conversation, $user),
                    'messages' => $page['messages'],
                    'has_more' => $page['has_more'],
                    'receipts' => $presenter->receipts($conversation, $user),
                    'thread' => $thread ? [
                        'root' => $presenter->present(collect([$thread]), $user)[0],
                        'replies' => $presenter->messages($conversation, $user, null, $thread->id)['messages'],
                    ] : null,
                ];
            }
        }

        $manage = $this->access()->managesChat();
        $open = $projects->visibleProjects($user)
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get(['id', 'company_id', 'name', 'key', 'color', 'archived_at']);
        $projects->loadRoles($user, $open);

        return Inertia::render('chat/index', [
            'conversations' => $presenter->list($user),
            'active' => $active,
            'people' => $presenter->people($company, $user),
            'search' => ! empty($filters['q']) ? ['q' => $filters['q'], 'results' => $presenter->search($user, $filters['q'])] : null,
            'browse' => ! empty($filters['browse']) ? $this->browse($user) : null,
            'canCreateRoom' => $this->access()->canCreateRoom($user),
            'canManageChat' => $manage,
            'settings' => $manage ? $settings->present($company) : null,
            'retentionChoices' => ChatSettings::RETENTION_DAYS,
            'emojis' => MessageReaction::EMOJIS,
            'projects' => $open
                ->filter(fn (Project $p) => $projects->canEdit($user, $p))
                ->map(fn (Project $p) => ['id' => $p->id, 'name' => $p->name, 'key' => $p->key, 'color' => $p->color])
                ->values()
                ->all(),
            'companyId' => $company->id,
        ]);
    }

    /**
     * Older messages of a chat or a thread, for scrolling back.
     */
    public function older(Request $request, Company $company, Conversation $conversation, ChatPresenter $presenter): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        $data = $request->validate(['before' => ['nullable', 'integer'], 'thread' => ['nullable', 'integer']]);

        return response()->json($presenter->messages(
            $conversation,
            $request->user(),
            isset($data['before']) ? (int) $data['before'] : null,
            isset($data['thread']) ? (int) $data['thread'] : null,
        ));
    }

    public function direct(Request $request, Company $company, StartChat $start): RedirectResponse
    {
        $data = $request->validate(ChatRules::direct());

        return $this->open($company, $start->direct($request->user(), (int) $data['user_id']));
    }

    public function group(Request $request, Company $company, StartChat $start): RedirectResponse
    {
        /** @var array{user_ids: array<int, int>, name?: string|null} $data */
        $data = $request->validate(ChatRules::group());

        return $this->open($company, $start->group($request->user(), $data['user_ids'], $data['name'] ?? null));
    }

    public function room(Request $request, Company $company, ManageRooms $rooms): RedirectResponse
    {
        /** @var array{name: string, description?: string|null, visibility: string, member_ids?: array<int, int>} $data */
        $data = $request->validate(ChatRules::room());

        return $this->open($company, $rooms->create($request->user(), $data));
    }

    public function update(Request $request, Company $company, Conversation $conversation, ManageRooms $rooms): RedirectResponse
    {
        $this->authorizeView($request, $conversation);
        /** @var array{name?: string, description?: string|null, visibility?: string} $data */
        $data = $request->validate(ChatRules::room(partial: true));

        $rooms->update($conversation, $request->user(), $data);

        return back();
    }

    public function addMembers(Request $request, Company $company, Conversation $conversation, ManageRooms $rooms): RedirectResponse
    {
        $this->authorizeView($request, $conversation);
        /** @var array{user_ids: array<int, int>} $data */
        $data = $request->validate(ChatRules::members());

        $rooms->addMembers($conversation, $request->user(), $data['user_ids']);

        return back();
    }

    public function removeMember(Request $request, Company $company, Conversation $conversation, int $user, ManageRooms $rooms): RedirectResponse
    {
        $this->authorizeView($request, $conversation);

        $rooms->removeMember($conversation, $request->user(), $user);

        return $user === $request->user()->id ? to_route('chat.index', [$company]) : back();
    }

    public function role(Request $request, Company $company, Conversation $conversation, int $user, ManageRooms $rooms): RedirectResponse
    {
        $this->authorizeView($request, $conversation);
        $data = $request->validate(ChatRules::role());

        $rooms->setRole($conversation, $request->user(), $user, ChatRole::from($data['role']));

        return back();
    }

    public function join(Request $request, Company $company, Conversation $conversation, ManageRooms $rooms): RedirectResponse
    {
        $this->authorizeView($request, $conversation);

        $rooms->join($conversation, $request->user());

        return $this->open($company, $conversation);
    }

    public function archive(Request $request, Company $company, Conversation $conversation, ManageRooms $rooms): RedirectResponse
    {
        $this->authorizeView($request, $conversation);

        $rooms->archive($conversation, $request->user(), $request->boolean('archived', true));

        Inertia::flash('toast', ['type' => 'success', 'message' => $request->boolean('archived', true) ? __('chat.archived') : __('chat.restored')]);

        return back();
    }

    public function read(Request $request, Company $company, Conversation $conversation, ManageMessages $messages): RedirectResponse
    {
        $this->authorizeView($request, $conversation);
        $data = $request->validate(['message_id' => ['nullable', 'integer']]);

        $messages->markRead($conversation, $request->user(), isset($data['message_id']) ? (int) $data['message_id'] : null);

        return back();
    }

    public function mute(Request $request, Company $company, Conversation $conversation, ManageMessages $messages): RedirectResponse
    {
        $this->authorizeView($request, $conversation);

        $messages->mute($conversation, $request->user(), $request->boolean('muted', true));

        return back();
    }

    public function settings(Request $request, Company $company, ChatSettings $settings): RedirectResponse
    {
        abort_unless($this->access()->managesChat(), 403);
        $data = $request->validate(ChatRules::settings());

        $settings->save($company, [
            'room_creators' => RoomCreators::from($data['room_creators']),
            'retention_days' => isset($data['retention_days']) ? (int) $data['retention_days'] : null,
            'guests' => (bool) $data['guests'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('chat.settings_saved')]);

        return back();
    }

    /**
     * Public rooms to browse, with whether the viewer is in each.
     *
     * @return array<int, array<string, mixed>>
     */
    private function browse(User $user): array
    {
        if ($this->access()->isGuest($user->id)) {
            return [];
        }

        return $this->access()->publicRooms()
            ->withCount('members')
            ->with(['members' => fn ($q) => $q->where('user_id', $user->id)])
            ->orderByRaw('archived_at is not null')
            ->orderBy('name')
            ->limit(200)
            ->get()
            ->map(fn (Conversation $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => $c->description,
                'members' => (int) $c->getAttribute('members_count'),
                'joined' => $c->members->isNotEmpty(),
                'archived' => $c->isArchived(),
            ])
            ->values()
            ->all();
    }

    private function authorizeView(Request $request, Conversation $conversation): void
    {
        // Chats the person can't see don't exist for them.
        abort_unless($this->access()->canView($request->user(), $conversation), 404);
    }

    private function open(Company $company, Conversation $conversation): RedirectResponse
    {
        return redirect()->to(route('chat.index', [$company]).'?c='.$conversation->id);
    }
}
