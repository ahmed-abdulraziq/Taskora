<?php

namespace App\Http\Controllers\Meetings;

use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Meetings\Actions\RespondToMeeting;
use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Support\MeetingMail;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Answering an invite from the email, without signing in (T-310). The
 * link is signed for that attendee and answer. Opening it shows the
 * meeting and a button; only the button changes the answer, so mail
 * scanners that open links don't answer for people.
 */
class RsvpController extends Controller
{
    public function show(Request $request, int $attendee, string $response, MeetingMail $mail): Response
    {
        [$row, $meeting] = $this->find($attendee);
        $answer = AttendeeResponse::tryFrom($response);
        abort_unless($answer && $answer !== AttendeeResponse::Pending, 404);

        app()->setLocale($row->user->locale ?? ($meeting->company->locale ?: app()->getLocale()));

        return Inertia::render('meetings/rsvp', [
            'meeting' => [...$mail->params($meeting), 'cancelled' => $meeting->isCancelled(), 'company' => $meeting->company->name],
            'response' => $answer->value,
            'current' => $row->response->value,
            'series' => $request->boolean('series') && $meeting->series_id !== null,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, int $attendee, string $response, RespondToMeeting $respond, CurrentCompany $current): RedirectResponse
    {
        [$row, $meeting] = $this->find($attendee);
        $answer = AttendeeResponse::tryFrom($response);
        abort_unless($answer && $answer !== AttendeeResponse::Pending, 404);

        // The answer may cover the rest of a series: look that up inside
        // the meeting's company.
        $current->runAs($meeting->company, fn () => $respond->handle($row, $answer, $request->boolean('series')));

        return back();
    }

    /**
     * The link has no company in it, and the signature vouches for the id,
     * so the attendee is looked up outside the company scope (H7).
     *
     * @return array{0: MeetingAttendee, 1: Meeting}
     */
    private function find(int $id): array
    {
        $attendee = MeetingAttendee::query()->withoutGlobalScope(CompanyScope::class)->findOrFail($id);
        $meeting = $attendee->meeting()->withoutGlobalScope(CompanyScope::class)->with(['company', 'organizer'])->firstOrFail();
        $attendee->setRelation('meeting', $meeting);

        return [$attendee, $meeting];
    }
}
