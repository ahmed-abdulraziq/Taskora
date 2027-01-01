<?php

namespace App\Domain\Intake\Queries;

use App\Domain\Intake\Enums\FormTarget;
use App\Domain\Intake\Models\FormEntry;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Intake\Support\FormAccess;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Forms and what came in, for the web app and the API.
 */
class FormPresenter
{
    public function __construct(private FormAccess $access, private ProjectAccess $projects) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return array_values(RequestForm::query()->with(['project', 'owner'])->withCount('entries')->orderByDesc('id')->get()
            ->map(fn (RequestForm $form) => $this->form($form))->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function form(RequestForm $form): array
    {
        $form->loadMissing(['project', 'owner'])->loadCount('entries');

        return [
            'id' => $form->id,
            'name' => $form->name,
            'intro' => $form->intro,
            'thanks' => $form->thanks,
            'target' => $form->target->value,
            'project' => $form->project?->only(['id', 'key', 'name']),
            'owner' => $form->owner?->only(['id', 'name']),
            'asks' => $form->asks,
            'questions' => $form->questions,
            'open' => $form->open,
            // False while there's nowhere to put an answer.
            'takes_answers' => $this->access->takesAnswers($form),
            'entries_count' => (int) $form->entries_count,
            'url' => route('public-forms.show', ['token' => $form->token]),
        ];
    }

    /**
     * What came in, newest first.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function entries(RequestForm $form, User $user): LengthAwarePaginator
    {
        $page = $form->entries()->with(['lead', 'task.project'])->orderByDesc('id')->paginate(25)->withQueryString();
        $seesLeads = $this->access->canMakeLeads();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (FormEntry $entry) => [
            ...$entry->only(['id', 'name', 'email', 'phone', 'organization', 'message', 'answers']),
            'lead' => $seesLeads && $entry->lead ? ['id' => $entry->lead->id, 'stage' => $entry->lead->stage->value] : null,
            'task' => $entry->task && $this->projects->canView($user, $entry->task->project)
                ? ['project' => $entry->task->project->key, 'ref' => $entry->task->project->key.'-'.$entry->task->number, 'done' => $entry->task->completed_at !== null]
                : null,
            'created_at' => $entry->created_at?->toIso8601String(),
        ]);

        return $rows;
    }

    /**
     * What the form's page shows to anyone.
     *
     * @return array<string, mixed>
     */
    public function publicForm(RequestForm $form): array
    {
        return $form->only(['name', 'intro', 'asks', 'questions']);
    }

    /**
     * What a form can be set to.
     *
     * @return array<string, mixed>
     */
    public function options(User $user): array
    {
        $people = fn ($users) => $users->map(fn (User $u) => $u->only(['id', 'name']))->all();

        return [
            'leads' => $this->access->canMakeLeads(),
            'projects' => $this->access->projectsFor($user)->map(fn ($p) => $p->only(['id', 'key', 'name']))->all(),
            'sellers' => $this->access->canMakeLeads() ? $people($this->access->owners(FormTarget::Lead)) : [],
            'members' => $people($this->access->owners(FormTarget::Task)),
        ];
    }
}
