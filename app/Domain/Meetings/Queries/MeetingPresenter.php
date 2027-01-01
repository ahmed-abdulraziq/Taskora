<?php

namespace App\Domain\Meetings\Queries;

use App\Domain\Files\Models\File;
use App\Domain\Files\Queries\FileBrowser;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Meetings\Actions\LogMeetingTime;
use App\Domain\Meetings\Actions\SummarizeMeeting;
use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\OnlineOrigin;
use App\Domain\Meetings\Enums\SummaryStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingActionItem;
use App\Domain\Meetings\Models\MeetingAgendaItem;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Summaries\SummaryAccess;
use App\Domain\Meetings\Support\MeetingAccess;
use App\Domain\Meetings\Support\MeetingConnections;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Meetings as the web app and the API show them: a row for lists, and
 * the whole meeting for its page.
 */
class MeetingPresenter
{
    public function __construct(
        private MeetingAccess $access,
        private LogMeetingTime $time,
        private FileBrowser $files,
        private FileAccess $fileAccess,
        private MeetingConnections $connections,
        private SummarizeMeeting $summarize,
        private SummaryAccess $summaries,
    ) {}

    /**
     * The user's meetings (organized or invited to), upcoming first or
     * the most recent past ones.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function list(User $user, bool $past, ?int $projectId = null, int $limit = 100): Collection
    {
        return Meeting::query()
            ->for($user)
            ->with(['project', 'organizer', 'attendees', 'series'])
            ->when($projectId, fn (Builder $q) => $q->where('project_id', $projectId))
            ->when(
                $past,
                fn (Builder $q) => $q->where('ends_at', '<', now())->orderByDesc('starts_at'),
                fn (Builder $q) => $q->where('ends_at', '>=', now())->orderBy('starts_at'),
            )
            ->limit($limit)
            ->get()
            ->map(fn (Meeting $m) => $this->summary($m, $user));
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(Meeting $meeting, User $user): array
    {
        $mine = $meeting->attendeeFor($user);

        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'starts_at' => $meeting->starts_at->toIso8601String(),
            'ends_at' => $meeting->ends_at->toIso8601String(),
            'provider' => $meeting->provider->value,
            'location' => $meeting->location,
            'join_url' => $meeting->join_url,
            'status' => $meeting->status->value,
            'recurring' => $meeting->series_id !== null,
            'frequency' => $meeting->series?->frequency->value,
            'project' => $meeting->project ? [
                'id' => $meeting->project->id,
                'key' => $meeting->project->key,
                'name' => $meeting->project->name,
                'color' => $meeting->project->color,
            ] : null,
            'organizer' => $this->person($meeting->organizer),
            'is_organizer' => $meeting->organizer_id === $user->id,
            'my_response' => $mine?->response->value,
            'attendee_count' => $meeting->attendees->count(),
            'accepted_count' => $meeting->attendees->filter(fn (MeetingAttendee $a) => $a->response === AttendeeResponse::Accepted)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Meeting $meeting, User $user): array
    {
        $meeting->load(['company', 'project', 'organizer', 'series', 'attendees.user', 'agendaItems', 'actionItems.assignee', 'actionItems.task.project']);
        $mine = $meeting->attendeeFor($user);
        $canEdit = $this->access->canEdit($user, $meeting);

        return [
            ...$this->summary($meeting, $user),
            'description' => $meeting->description,
            'attendees' => $meeting->attendees
                ->sortBy(fn (MeetingAttendee $a) => [$a->user_id === $meeting->organizer_id ? 0 : 1, $a->displayName()])
                ->map(fn (MeetingAttendee $a) => [
                    'id' => $a->id,
                    'person' => $this->person($a->user),
                    'email' => $a->user ? $a->user->email : $a->email,
                    'response' => $a->response->value,
                    'attended' => $a->attended,
                    'attendance_source' => $a->attendance_source?->value,
                    'is_organizer' => $a->user_id === $meeting->organizer_id,
                ])
                ->values()
                ->all(),
            'agenda' => $meeting->agendaItems->map(fn (MeetingAgendaItem $i) => [
                'id' => $i->id,
                'title' => $i->title,
                'duration_minutes' => $i->duration_minutes,
            ])->values()->all(),
            'minutes' => $meeting->minutes,
            'decisions' => $meeting->decisions,
            'minutes_closed_at' => $meeting->minutes_closed_at?->toIso8601String(),
            'action_items' => $meeting->actionItems->map(fn (MeetingActionItem $i) => [
                'id' => $i->id,
                'title' => $i->title,
                'assignee' => $this->person($i->assignee),
                'due_on' => $i->due_on?->toDateString(),
                'task' => $i->task ? ['id' => $i->task->id, 'ref' => $i->task->ref, 'title' => $i->task->title] : null,
            ])->values()->all(),
            'files' => $this->filesOf($meeting, $user),
            'folder_id' => $meeting->folder_id,
            'series_id' => $meeting->series_id,
            'duration_minutes' => $meeting->durationMinutes(),
            'summary' => $this->draft($meeting, $canEdit),
            'online' => $this->online($meeting, $canEdit),
            'can' => [
                'edit' => $canEdit,
                'attend' => $mine !== null,
            ],
            'me' => $mine ? [
                'attendee_id' => $mine->id,
                'response' => $mine->response->value,
                'attended' => $mine->attended,
                'time_suggestion' => $this->time->suggestion($mine->setRelation('meeting', $meeting)),
            ] : null,
            // Tasks to log the meeting's time on.
            'tasks' => $meeting->project_id && $mine
                ? Task::query()->where('project_id', $meeting->project_id)->whereNull('completed_at')
                    ->orderByDesc('updated_at')->limit(200)->get(['id', 'project_id', 'number', 'title'])
                    ->map(fn (Task $t) => ['id' => $t->id, 'ref' => $meeting->project->key.'-'.$t->number, 'title' => $t->title])
                    ->values()->all()
                : [],
        ];
    }

    /**
     * The draft of the minutes, for whoever writes them; null when the
     * server has no key for summaries or the minutes are already sent.
     *
     * @return array<string, mixed>|null
     */
    private function draft(Meeting $meeting, bool $canEdit): ?array
    {
        if (! $canEdit || $meeting->isCancelled() || $meeting->minutes_closed_at || ! $this->summaries->available()) {
            return null;
        }

        $on = $this->summaries->on($meeting->company);
        $current = $on ? $this->summarize->current($meeting) : null;

        return [
            'on' => $on,
            'can_turn_on' => $this->access->managesAll(),
            'left' => $on ? $this->summaries->left() : 0,
            'status' => $current?->status === SummaryStatus::Failed && ! $current->error ? null : $current?->status->value,
            'error' => $current?->error,
            'draft' => $current?->draft,
        ];
    }

    /**
     * The meeting's Teams or Google Meet side (T-308, T-309, T-503): why it refused,
     * what can be done about it, and who the attendance report found,
     * one row per person with their time there.
     *
     * @return array<string, mixed>
     */
    private function online(Meeting $meeting, bool $canEdit): array
    {
        $open = $canEdit && ! $meeting->isCancelled();
        $online = $meeting->isOnline();
        $linkable = $open ? array_values(array_map(
            fn (MeetingProvider $p) => $p->value,
            array_filter(MeetingProvider::online(), fn (MeetingProvider $p) => $this->connections->canLink($meeting->company, $p)),
        )) : [];

        return [
            'error' => $online ? $meeting->online_error : null,
            'linked' => $meeting->created_via === OnlineOrigin::Linked,
            'can_retry' => $open && $online && ! $meeting->join_url && ! $meeting->hasEnded(),
            'can_link' => $open && $linkable !== [],
            'link_services' => $linkable,
            'can_sync' => $open && $online && $meeting->external_id !== null && $meeting->starts_at->isPast(),
            'reads_attendance' => $online && $meeting->external_id !== null,
            'attendance_synced_at' => $meeting->attendance_synced_at?->toIso8601String(),
            'attendance' => $online ? $this->onlineAttendance($meeting) : [],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function onlineAttendance(Meeting $meeting): array
    {
        $people = [];

        foreach ($meeting->attendanceRecords()->with('user')->get() as $record) {
            $key = $record->user_id ? 'u'.$record->user_id : 'e'.($record->email ?? $record->name);
            $person = $people[$key] ?? [
                'person' => $this->person($record->user),
                'name' => $record->user->name ?? $record->name,
                'email' => $record->email,
                'role' => $record->role,
                'matched' => $record->user_id !== null,
                'seconds' => 0,
                'joined_at' => $record->joined_at->toIso8601String(),
                'left_at' => $record->left_at->toIso8601String(),
                'times' => 0,
            ];

            $person['seconds'] += $record->duration_seconds;
            $person['times']++;
            $person['left_at'] = max($person['left_at'], $record->left_at->toIso8601String());
            $people[$key] = $person;
        }

        usort($people, fn (array $a, array $b) => $b['seconds'] <=> $a['seconds']);

        return $people;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filesOf(Meeting $meeting, User $user): array
    {
        if (! $meeting->folder_id) {
            return [];
        }

        return File::query()
            ->with(['uploader', 'currentVersion', 'folder'])
            ->where('folder_id', $meeting->folder_id)
            ->orderBy('name')
            ->get()
            ->filter(fn (File $f) => $this->fileAccess->levelFor($user, $f) !== null)
            ->map(fn (File $f) => $this->files->file($f, $user))
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, name: string, avatar_url: string|null}|null
     */
    private function person(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->name, 'avatar_url' => $user->avatar_url] : null;
    }
}
