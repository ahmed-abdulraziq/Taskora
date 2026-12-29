<?php

namespace App\Http\Controllers\Chat;

use App\Domain\Chat\Actions\ManageMessages;
use App\Domain\Chat\Actions\SendMessage;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\Message;
use App\Domain\Chat\Support\ChatAccess;
use App\Domain\Companies\Models\Company;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\ChatRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Sending messages and everything done to one (T-410, T-412).
 */
class MessageController extends Controller
{
    /**
     * Resolved per call: the router keeps controllers between requests
     * (tests, Octane), and ChatAccess caches who is in what.
     */
    private function access(): ChatAccess
    {
        return app(ChatAccess::class);
    }

    public function store(Request $request, Company $company, Conversation $conversation, SendMessage $send): RedirectResponse
    {
        abort_unless($this->access()->canView($request->user(), $conversation), 404);
        /** @var array{body?: string|null, parent_id?: int|null, mentions?: array<int, int>, mention_room?: bool} $data */
        $data = $request->validate(ChatRules::message());

        $send->handle($conversation, $request->user(), $data, $request->file('files', []));

        return back();
    }

    public function update(Request $request, Company $company, Message $message, ManageMessages $messages): RedirectResponse
    {
        $this->authorizeView($request, $message);
        $data = $request->validate(ChatRules::message(partial: true));

        $messages->edit($message, $request->user(), (string) ($data['body'] ?? ''));

        return back();
    }

    public function destroy(Request $request, Company $company, Message $message, ManageMessages $messages): RedirectResponse
    {
        $this->authorizeView($request, $message);

        $messages->delete($message, $request->user());

        return back();
    }

    public function react(Request $request, Company $company, Message $message, ManageMessages $messages): RedirectResponse
    {
        $this->authorizeView($request, $message);
        $data = $request->validate(ChatRules::reaction());

        $messages->react($message, $request->user(), $data['emoji']);

        return back();
    }

    public function pin(Request $request, Company $company, Message $message, ManageMessages $messages): RedirectResponse
    {
        $this->authorizeView($request, $message);

        $messages->pin($message, $request->user(), $request->boolean('pinned', true));

        return back();
    }

    public function task(Request $request, Company $company, Message $message, ManageMessages $messages): RedirectResponse
    {
        $this->authorizeView($request, $message);
        /** @var array{project_id: int, title?: string|null, assignee_id?: int|null, due_on?: string|null} $data */
        $data = $request->validate(ChatRules::task());

        $task = $messages->toTask($message, $request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('tasks.created', ['ref' => $task->ref])]);

        return back();
    }

    private function authorizeView(Request $request, Message $message): void
    {
        abort_unless($this->access()->canView($request->user(), $message->conversation), 404);
    }
}
