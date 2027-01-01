<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Enums\SummaryStatus;
use App\Domain\Meetings\Jobs\WriteMeetingSummary;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAgendaItem;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Models\MeetingSummary;
use App\Domain\Meetings\Summaries\MeetingSummarizer;
use App\Domain\Meetings\Summaries\SummaryAccess;
use App\Domain\Meetings\Summaries\SummaryException;
use App\Domain\Meetings\Summaries\SummaryRequest;
use App\Domain\Meetings\Summaries\Transcript;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A draft of the minutes, decisions and action items from the meeting's
 * text. Nothing reaches the minutes until whoever runs the meeting has
 * read the draft and used it.
 */
class SummarizeMeeting
{
    private const MIN = 80;

    /** Minutes after which a summary nobody finished has failed. */
    private const STUCK = 15;

    public function __construct(
        private SummaryAccess $access,
        private MeetingSummarizer $summarizer,
        private RecordMinutes $minutes,
        private ManageActionItems $items,
        private CompanyCalendar $calendar,
    ) {}

    public function start(Meeting $meeting, User $actor, string $text): MeetingSummary
    {
        $this->minutes->assertOpen($meeting);

        if (! $this->access->on($meeting->company)) {
            throw ValidationException::withMessages(['text' => __('meetings.summary.errors.off')]);
        }

        $text = Transcript::clean($text);

        if (mb_strlen($text) < self::MIN) {
            throw ValidationException::withMessages(['text' => __('meetings.summary.errors.short')]);
        }

        if (mb_strlen($text) > Transcript::MAX) {
            throw ValidationException::withMessages(['text' => __('meetings.summary.errors.long')]);
        }

        $summary = DB::transaction(function () use ($meeting, $actor, $text) {
            // One at a time: two clicks don't pay for two.
            Meeting::query()->whereKey($meeting->id)->lockForUpdate()->first();

            if ($this->current($meeting)?->status === SummaryStatus::Pending) {
                throw ValidationException::withMessages(['text' => __('meetings.summary.errors.pending')]);
            }

            if ($this->access->left() < 1) {
                throw ValidationException::withMessages(['text' => __('meetings.summary.errors.limit')]);
            }

            $this->closeOpen($meeting);

            return MeetingSummary::query()->create([
                'company_id' => $meeting->company_id,
                'meeting_id' => $meeting->id,
                'user_id' => $actor->id,
                'status' => SummaryStatus::Pending,
                'transcript' => $text,
            ]);
        });

        WriteMeetingSummary::dispatch($meeting->company_id, $summary->id)->afterCommit();

        return $summary;
    }

    /**
     * Runs in the queue.
     */
    public function write(MeetingSummary $summary): void
    {
        if ($summary->status !== SummaryStatus::Pending || $summary->transcript === null) {
            return;
        }

        $meeting = $summary->meeting;
        $people = $this->people($meeting);

        try {
            $result = $this->summarizer->summarize(new SummaryRequest(
                title: $meeting->title,
                date: $meeting->starts_at->setTimezone($this->calendar->timezone())->format('l Y-m-d'),
                language: ($summary->user->locale ?? $meeting->company->locale) === 'ar' ? 'ar' : 'en',
                agenda: array_values($meeting->agendaItems->map(fn (MeetingAgendaItem $item) => $item->title)->all()),
                people: $people,
                transcript: $summary->transcript,
            ));
            $summary->fill([
                'status' => SummaryStatus::Ready,
                'draft' => $this->checked($result->draft, $people),
                'input_tokens' => $result->inputTokens,
                'output_tokens' => $result->outputTokens,
                'transcript' => null,
            ])->save();
        } catch (SummaryException $e) {
            report($e);
            $this->fail($summary, $e->reason);
        } catch (Throwable $e) {
            report($e);
            $this->fail($summary, SummaryException::UNAVAILABLE);
        }
    }

    public function fail(MeetingSummary $summary, string $reason): void
    {
        $summary->fill(['status' => SummaryStatus::Failed, 'error' => $reason, 'transcript' => null])->save();
    }

    /**
     * What the meeting's page shows: the last one, unless it was used or
     * thrown away.
     */
    public function current(Meeting $meeting): ?MeetingSummary
    {
        $summary = MeetingSummary::query()->where('meeting_id', $meeting->id)->latest('id')->first();

        if (! $summary || $summary->status === SummaryStatus::Closed) {
            return null;
        }

        if ($summary->status === SummaryStatus::Pending && $summary->created_at?->lessThan(now()->subMinutes(self::STUCK))) {
            $this->fail($summary, SummaryException::UNAVAILABLE);
        }

        return $summary;
    }

    /**
     * Adds what was kept of the draft, after what's already written.
     *
     * @param  array{minutes?: string|null, decisions?: string|null, items?: list<array{title: string, assignee_id?: int|null, due_on?: string|null}>}  $data
     */
    public function use(Meeting $meeting, User $actor, array $data): void
    {
        $join = fn (?string $old, ?string $new) => trim(trim((string) $old)."\n\n".trim((string) $new)) ?: null;

        DB::transaction(function () use ($meeting, $actor, $data, $join) {
            $summary = $this->current($meeting);

            if ($summary?->status !== SummaryStatus::Ready) {
                throw ValidationException::withMessages(['summary' => __('meetings.summary.errors.gone')]);
            }

            $minutes = $join($meeting->minutes, $data['minutes'] ?? null);
            $decisions = $join($meeting->decisions, $data['decisions'] ?? null);

            if (mb_strlen((string) $minutes) > 20000 || mb_strlen((string) $decisions) > 10000) {
                throw ValidationException::withMessages(['summary' => __('meetings.summary.errors.full')]);
            }

            $this->minutes->save($meeting, ['minutes' => $minutes, 'decisions' => $decisions]);

            foreach ($data['items'] ?? [] as $item) {
                $this->items->add($meeting, $actor, $item);
            }

            $this->closeOpen($meeting);
        });
    }

    public function dismiss(Meeting $meeting): void
    {
        $this->closeOpen($meeting);
    }

    private function closeOpen(Meeting $meeting): void
    {
        // One that failed stays failed, so it isn't counted.
        MeetingSummary::query()->where('meeting_id', $meeting->id)->where('status', SummaryStatus::Ready)
            ->update(['status' => SummaryStatus::Closed, 'draft' => null]);
        MeetingSummary::query()->where('meeting_id', $meeting->id)->where('status', SummaryStatus::Failed)
            ->whereNotNull('error')->update(['error' => null]);
    }

    /**
     * Attendees an action item can go to.
     *
     * @return array<int, string>
     */
    private function people(Meeting $meeting): array
    {
        $allowed = $meeting->project
            ? $meeting->project->members()->pluck('users.id')->all()
            : $meeting->company->memberships()->where('status', 'active')->pluck('user_id')->all();
        $people = [];

        foreach ($meeting->attendees()->with('user')->get() as $attendee) {
            /** @var MeetingAttendee $attendee */
            if ($attendee->user && in_array($attendee->user_id, $allowed)) {
                $people[$attendee->user->id] = $attendee->user->name;
            }
        }

        return $people;
    }

    /**
     * Only what the minutes can hold, and people who were there.
     *
     * @param  array<mixed>  $draft
     * @param  array<int, string>  $people
     * @return array{minutes: string, decisions: string, items: list<array{title: string, assignee_id: int|null, due_on: string|null}>}
     */
    private function checked(array $draft, array $people): array
    {
        $text = fn (mixed $value, int $max) => is_string($value) ? mb_substr(trim($value), 0, $max) : '';
        $items = [];

        foreach (is_array($draft['action_items'] ?? null) ? $draft['action_items'] : [] as $item) {
            $title = is_array($item) ? $text($item['title'] ?? null, 200) : '';

            if ($title === '' || count($items) >= 50) {
                continue;
            }

            $assignee = $item['assignee_id'] ?? null;
            $due = $item['due_on'] ?? null;
            $items[] = [
                'title' => $title,
                'assignee_id' => is_int($assignee) && isset($people[$assignee]) ? $assignee : null,
                'due_on' => is_string($due) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $due, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $due : null,
            ];
        }

        $checked = ['minutes' => $text($draft['minutes'] ?? null, 15000), 'decisions' => $text($draft['decisions'] ?? null, 8000), 'items' => $items];

        if ($checked['minutes'] === '' && $checked['decisions'] === '' && $items === []) {
            throw new SummaryException(SummaryException::UNUSABLE);
        }

        return $checked;
    }
}
