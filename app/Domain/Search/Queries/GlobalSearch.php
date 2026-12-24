<?php

namespace App\Domain\Search\Queries;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Support\Erp;
use App\Domain\Files\Queries\FileBrowser;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Support\MeetingAccess;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * One search over the whole company: tasks, projects, clients, people,
 * meetings, files, and the ERP's quotes and statements. Each kind shows
 * only what the person can already open, by the same rules as its page.
 *
 * @phpstan-type Result array{kind: string, id: int, ref: string|null, title: string, detail: string|null, done: bool}
 */
class GlobalSearch
{
    /** Shorter than this matches nearly everything. */
    public const MIN_LENGTH = 2;

    private const PER_KIND = 5;

    public function __construct(
        private CurrentCompany $current,
        private ProjectAccess $projects,
        private MeetingAccess $meetings,
        private FileBrowser $files,
        private Erp $erp,
    ) {}

    /**
     * The best few of each kind.
     *
     * @return list<Result>
     */
    public function for(User $user, string $text): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($text) < self::MIN_LENGTH) {
            return [];
        }

        return [
            ...$this->tasks($user, $text),
            ...$this->projects($user, $text),
            ...$this->clients($text),
            ...$this->leads($text),
            ...$this->people($text),
            ...$this->meetings($user, $text),
            ...$this->documents($text),
            ...$this->files($user, $text),
        ];
    }

    /**
     * By title or by reference ("WEB-12"); open ones first.
     *
     * @return array<int, Result>
     */
    private function tasks(User $user, string $text): array
    {
        $visible = $this->projects->visibleProjects($user)->select('id');
        $byRef = Task::query()->whereRef($text)->whereIn('project_id', $visible)->with('project:id,company_id,key,name')->first();

        $byTitle = Task::query()
            ->whereIn('project_id', $visible)
            ->when($byRef, fn ($q, Task $task) => $q->whereKeyNot($task->id))
            ->tap(fn ($q) => $this->matching($q, ['title'], $text))
            ->with('project:id,company_id,key,name')
            ->orderByRaw('completed_at IS NOT NULL')
            ->tap(fn ($q) => $this->startingFirst($q, 'title', $text))
            ->orderByDesc('updated_at')
            ->limit(self::PER_KIND)
            ->get();

        return $byTitle->when($byRef !== null, fn ($tasks) => $tasks->prepend($byRef))
            ->map(fn (Task $task) => $this->result('task', $task->id, $task->title, $task->project->name, $task->project->key.'-'.$task->number, $task->completed_at !== null))
            ->all();
    }

    /**
     * @return array<int, Result>
     */
    private function projects(User $user, string $text): array
    {
        return $this->projects->visibleProjects($user)
            ->tap(fn ($q) => $this->matching($q, ['name', 'key'], $text))
            ->orderByRaw('archived_at IS NOT NULL')
            ->tap(fn ($q) => $this->startingFirst($q, 'name', $text))
            ->orderBy('name')
            ->limit(self::PER_KIND)
            ->get()
            ->map(fn (Project $project) => $this->result('project', $project->id, $project->name, null, $project->key, $project->isArchived()))
            ->all();
    }

    /**
     * @return array<int, Result>
     */
    private function clients(string $text): array
    {
        if (! $this->current->can(CompanyPermission::ManageClients) && ! $this->sales()) {
            return [];
        }

        return Client::query()
            ->whereNull('archived_at')
            ->tap(fn ($q) => $this->matching($q, ['name', 'contact_name', 'contact_email'], $text))
            ->tap(fn ($q) => $this->startingFirst($q, 'name', $text))
            ->orderBy('name')
            ->limit(self::PER_KIND)
            ->get()
            ->map(fn (Client $client) => $this->result('client', $client->id, $client->name, $client->contact_name))
            ->all();
    }

    /**
     * Possible clients; open ones first.
     *
     * @return array<int, Result>
     */
    private function leads(string $text): array
    {
        if (! $this->sales()) {
            return [];
        }

        return Lead::query()
            ->tap(fn ($q) => $this->matching($q, ['name', 'contact_name', 'email', 'phone'], $text))
            ->orderByRaw('closed_at IS NOT NULL')
            ->tap(fn ($q) => $this->startingFirst($q, 'name', $text))
            ->orderBy('name')
            ->limit(self::PER_KIND)
            ->get()
            ->map(fn (Lead $lead) => $this->result('lead', $lead->id, $lead->name, $lead->contact_name, null, ! $lead->stage->isOpen()))
            ->all();
    }

    /**
     * @return array<int, Result>
     */
    private function people(string $text): array
    {
        if (! $this->current->can(CompanyPermission::ViewMembers)) {
            return [];
        }

        return Membership::query()
            ->where('company_id', $this->current->id())
            ->where('status', MemberStatus::Active)
            ->whereHas('user', fn ($q) => $this->matching($q, ['name', 'email'], $text))
            ->with('user:id,name,email')
            ->limit(self::PER_KIND)
            ->get()
            ->map(fn (Membership $member) => $this->result('person', $member->user_id, $member->user->name, $member->user->email))
            ->all();
    }

    /**
     * The latest first.
     *
     * @return array<int, Result>
     */
    private function meetings(User $user, string $text): array
    {
        return Meeting::query()
            ->when(! $this->meetings->managesAll(), fn ($q) => $q->for($user))
            ->tap(fn ($q) => $this->matching($q, ['title'], $text))
            ->latest('starts_at')
            ->limit(self::PER_KIND)
            ->get()
            ->map(fn (Meeting $meeting) => $this->result('meeting', $meeting->id, $meeting->title, $meeting->starts_at->toIso8601String()))
            ->all();
    }

    /**
     * @return array<int, Result>
     */
    private function documents(string $text): array
    {
        if (! $this->sales()) {
            return [];
        }

        return ErpDocument::query()
            ->tap(fn ($q) => $this->matching($q, ['number', 'title'], $text))
            ->with('client:id,company_id,name')
            ->latest('id')
            ->limit(self::PER_KIND)
            ->get()
            ->map(fn (ErpDocument $document) => $this->result(
                $document->type->value,
                $document->id,
                $document->title ?: (string) $document->number,
                $document->client?->name,
                $document->number,
            ))
            ->all();
    }

    /**
     * @return array<int, Result>
     */
    private function files(User $user, string $text): array
    {
        return array_map(
            fn (array $file) => $this->result('file', (int) $file['id'], (string) $file['name'], null),
            array_slice(array_values(array_filter(
                $this->files->search($user, $text),
                fn (array $file) => empty($file['locked_out']),
            )), 0, self::PER_KIND),
        );
    }

    private function sales(): bool
    {
        return $this->erp->visibleTo($this->current->membership()) && $this->erp->enabled() && $this->erp->sales();
    }

    /**
     * Every word is somewhere in one of the columns, in any order.
     *
     * @param  Builder  $query
     * @param  non-empty-list<string>  $columns
     */
    private function matching($query, array $columns, string $text): void
    {
        foreach (array_slice(explode(' ', $text), 0, 6) as $word) {
            $query->where(function ($q) use ($columns, $word) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', '%'.addcslashes($word, '%_\\').'%');
                }
            });
        }
    }

    /**
     * @param  Builder  $query
     * @param  'name'|'title'  $column
     */
    private function startingFirst($query, string $column, string $text): void
    {
        $query->orderByRaw($column === 'name' ? 'case when name like ? then 0 else 1 end' : 'case when title like ? then 0 else 1 end', [addcslashes($text, '%_\\').'%']);
    }

    /**
     * @return Result
     */
    private function result(string $kind, int $id, string $title, ?string $detail, ?string $ref = null, bool $done = false): array
    {
        return ['kind' => $kind, 'id' => $id, 'ref' => $ref, 'title' => $title, 'detail' => $detail ?: null, 'done' => $done];
    }
}
