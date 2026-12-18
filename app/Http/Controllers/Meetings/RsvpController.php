<?php

namespace App\Http\Controllers\Meetings;

use App\Domain\Meetings\Actions\RespondToMeeting;
use App\Domain\Meetings\Enums\AttendeeResponse;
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
    public function show(Request $request, MeetingAttendee $attendee, string $response, MeetingMail $mail): Response
    {
        $meeting = $attendee->meeting()->withoutGlobalScopes()->with(['company', 'organizer'])->firstOrFail();
        $answer = AttendeeResponse::tryFrom($response);
        abort_unless($answer && $answer !== AttendeeResponse::Pending, 404);

        app()->setLocale($attendee->user->locale ?? ($meeting->company->locale ?: app()->getLocale()));

        return Inertia::render('meetings/rsvp', [
            'meeting' => [...$mail->params($meeting), 'cancelled' => $meeting->isCancelled(), 'company' => $meeting->company->name],
            'response' => $answer->value,
            'current' => $attendee->response->value,
            'series' => $request->boolean('series') && $meeting->series_id !== null,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, MeetingAttendee $attendee, string $response, RespondToMeeting $respond): RedirectResponse
    {
        $answer = AttendeeResponse::tryFrom($response);
        abort_unless($answer && $answer !== AttendeeResponse::Pending, 404);
        $attendee->setRelation('meeting', $attendee->meeting()->withoutGlobalScopes()->firstOrFail());

        $respond->handle($attendee, $answer, $request->boolean('series'));

        return back();
    }
}
