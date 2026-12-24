<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Chat\Actions\ManageMessages;
use App\Domain\Chat\Actions\ManageRooms;
use App\Domain\Chat\Actions\MarkDelivered;
use App\Domain\Chat\Actions\SendMessage;
use App\Domain\Chat\Actions\StartChat;
use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Chat\Enums\RoomCreators;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\Message;
use App\Domain\Chat\Queries\ChatPresenter;
use App\Domain\Chat\Support\ChatAccess;
use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Chat\Support\ChatSettings;
use App\Domain\Companies\Support\CurrentCompany;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\ChatRules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Chat for the mobile app (T-410 to T-414). Same Actions as the web app.
 * Changes to a chat answer with the chat as it is now; changes to a
 * message answer with the message.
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

    private function presenter(): ChatPresenter
    {
        return app(ChatPresenter::class);
    }

    public function index(Request $request, ChatRooms $rooms, MarkDelivered $delivered): JsonResponse
    {
        $rooms->syncFor($request->user());
        $delivered->handle($request->user());

        return response()->json(['data' => $this->presenter()->list($request->user())]);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeView($request, $conversation);

        return response()->json(['data' => $this->presenter()->detail($conversation, $request->user())]);
    }

    /**
     * A page of messages: before=<id> for older ones, thread=<id> for a
     * thread's replies. The chat's own come with how far everyone else got,
     * for the delivered and seen marks.
     */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        $data = $request->validate(['before' => ['nullable', 'integer'], 'thread' => ['nullable', 'integer']]);

        return response()->json([
            ...$this->presenter()->messages(
                $conversation,
                $request->user(),
                isset($data['before']) ? (int) $data['before'] : null,
                isset($data['thread']) ? (int) $data['thread'] : null,
            ),
            ...(isset($data['thread']) ? [] : ['receipts' => $this->presenter()->receipts($conversation, $request->user())]),
        ]);
    }

    public function direct(Request $request, StartChat $start): JsonResponse
    {
        $data = $request->validate(ChatRules::direct());

        return $this->chat($request, $start->direct($request->user(), (int) $data['user_id']), 201);
    }

    public function group(Request $request, StartChat $start): JsonResponse
    {
        /** @var array{user_ids: array<int, int>, name?: string|null} $data */
        $data = $request->validate(ChatRules::group());

        return $this->chat($request, $start->group($request->user(), $data['user_ids'], $data['name'] ?? null), 201);
    }

    public function room(Request $request, ManageRooms $rooms): JsonResponse
    {
        /** @var array{name: string, description?: string|null, visibility: string, member_ids?: array<int, int>} $data */
        $data = $request->validate(ChatRules::room());

        return $this->chat($request, $rooms->create($request->user(), $data), 201);
    }

    /**
     * Public rooms to browse.
     */
    public function rooms(Request $request): JsonResponse
    {
        if ($this->access()->isGuest($request->user()->id)) {
            return response()->json(['data' => []]);
        }

        return response()->json(['data' => $this->access()->publicRooms()
            ->withCount('members')
            ->orderBy('name')
            ->limit(200)
            ->get()
            ->map(fn (Conversation $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => $c->description,
                'members' => (int) $c->getAttribute('members_count'),
                'archived' => $c->isArchived(),
            ])
            ->values()
            ->all()]);
    }

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:100']]);

        return response()->json(['data' => $this->presenter()->search($request->user(), $data['q'])]);
    }

    public function update(Request $request, Conversation $conversation, ManageRooms $rooms): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        /** @var array{name?: string, description?: string|null, visibility?: string} $data */
        $data = $request->validate(ChatRules::room(partial: true));

        $rooms->update($conversation, $request->user(), $data);

        return $this->chat($request, $conversation);
    }

    public function addMembers(Request $request, Conversation $conversation, ManageRooms $rooms): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        /** @var array{user_ids: array<int, int>} $data */
        $data = $request->validate(ChatRules::members());

        $rooms->addMembers($conversation, $request->user(), $data['user_ids']);

        return $this->chat($request, $conversation);
    }

    public function removeMember(Request $request, Conversation $conversation, int $user, ManageRooms $rooms): Response
    {
        $this->authorizeView($request, $conversation);

        $rooms->removeMember($conversation, $request->user(), $user);

        return response()->noContent();
    }

    public function role(Request $request, Conversation $conversation, int $user, ManageRooms $rooms): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        $data = $request->validate(ChatRules::role());

        $rooms->setRole($conversation, $request->user(), $user, ChatRole::from($data['role']));

        return $this->chat($request, $conversation);
    }

    public function join(Request $request, Conversation $conversation, ManageRooms $rooms): JsonResponse
    {
        $this->authorizeView($request, $conversation);

        $rooms->join($conversation, $request->user());

        return $this->chat($request, $conversation);
    }

    public function archive(Request $request, Conversation $conversation, ManageRooms $rooms): JsonResponse
    {
        $this->authorizeView($request, $conversation);

        $rooms->archive($conversation, $request->user(), $request->boolean('archived', true));

        return $this->chat($request, $conversation);
    }

    public function read(Request $request, Conversation $conversation, ManageMessages $messages): Response
    {
        $this->authorizeView($request, $conversation);
        $data = $request->validate(['message_id' => ['nullable', 'integer']]);

        $messages->markRead($conversation, $request->user(), isset($data['message_id']) ? (int) $data['message_id'] : null);

        return response()->noContent();
    }

    public function mute(Request $request, Conversation $conversation, ManageMessages $messages): Response
    {
        $this->authorizeView($request, $conversation);

        $messages->mute($conversation, $request->user(), $request->boolean('muted', true));

        return response()->noContent();
    }

    public function send(Request $request, Conversation $conversation, SendMessage $send): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        /** @var array{body?: string|null, parent_id?: int|null, mentions?: array<int, int>, mention_room?: bool} $data */
        $data = $request->validate(ChatRules::message());

        $message = $send->handle($conversation, $request->user(), $data, $request->file('files', []));

        return $this->message($request, $message, 201);
    }

    public function edit(Request $request, Message $message, ManageMessages $messages): JsonResponse
    {
        $this->authorizeMessage($request, $message);
        $data = $request->validate(ChatRules::message(partial: true));

        $messages->edit($message, $request->user(), (string) ($data['body'] ?? ''));

        return $this->message($request, $message);
    }

    public function destroy(Request $request, Message $message, ManageMessages $messages): Response
    {
        $this->authorizeMessage($request, $message);

        $messages->delete($message, $request->user());

        return response()->noContent();
    }

    public function react(Request $request, Message $message, ManageMessages $messages): JsonResponse
    {
        $this->authorizeMessage($request, $message);
        $data = $request->validate(ChatRules::reaction());

        $messages->react($message, $request->user(), $data['emoji']);

        return $this->message($request, $message);
    }

    public function pin(Request $request, Message $message, ManageMessages $messages): JsonResponse
    {
        $this->authorizeMessage($request, $message);

        $messages->pin($message, $request->user(), $request->boolean('pinned', true));

        return $this->message($request, $message);
    }

    public function task(Request $request, Message $message, ManageMessages $messages): JsonResponse
    {
        $this->authorizeMessage($request, $message);
        /** @var array{project_id: int, title?: string|null, assignee_id?: int|null, due_on?: string|null} $data */
        $data = $request->validate(ChatRules::task());

        $task = $messages->toTask($message, $request->user(), $data);

        return response()->json(['data' => ['task_id' => $task->id, 'ref' => $task->ref]], 201);
    }

    public function settings(CurrentCompany $current, ChatSettings $settings): JsonResponse
    {
        abort_unless($this->access()->managesChat(), 403);

        return response()->json(['data' => $settings->present($current->get() ?? abort(404))]);
    }

    public function saveSettings(Request $request, CurrentCompany $current, ChatSettings $settings): JsonResponse
    {
        abort_unless($this->access()->managesChat(), 403);
        $data = $request->validate(ChatRules::settings());
        $company = $current->get() ?? abort(404);

        $settings->save($company, [
            'room_creators' => RoomCreators::from($data['room_creators']),
            'retention_days' => isset($data['retention_days']) ? (int) $data['retention_days'] : null,
            'guests' => (bool) $data['guests'],
        ]);

        return response()->json(['data' => $settings->present($company)]);
    }

    private function chat(Request $request, Conversation $conversation, int $status = 200): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->access()->flush();

        return response()->json(['data' => $this->presenter()->detail($conversation->fresh(['members.user']) ?? $conversation, $user)], $status);
    }

    private function message(Request $request, Message $message, int $status = 200): JsonResponse
    {
        $fresh = Message::query()->withTrashed()->findOrFail($message->id);

        return response()->json(['data' => $this->presenter()->present(collect([$fresh]), $request->user())[0]], $status);
    }

    private function authorizeView(Request $request, Conversation $conversation): void
    {
        abort_unless($this->access()->canView($request->user(), $conversation), 404);
    }

    private function authorizeMessage(Request $request, Message $message): void
    {
        abort_unless($this->access()->canView($request->user(), $message->conversation), 404);
    }
}
