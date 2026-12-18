<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use Carbon\CarbonInterface;

/**
 * The calendar file sent with invites (T-310), so the meeting can be
 * added to Outlook, Google Calendar or any other calendar. The same UID
 * with a higher SEQUENCE updates the event; METHOD:CANCEL removes it.
 */
class IcsCalendar
{
    /**
     * One file for one meeting, or for every meeting of a new series.
     *
     * @param  Meeting|iterable<Meeting>  $meetings
     */
    public function invite(Meeting|iterable $meetings, bool $cancel = false): string
    {
        $meetings = $meetings instanceof Meeting ? [$meetings] : $meetings;

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Taskora//Meetings//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:'.($cancel ? 'CANCEL' : 'REQUEST'),
        ];

        foreach ($meetings as $meeting) {
            array_push($lines, ...$this->event($meeting, $cancel));
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(fn (string $line) => $this->fold($line), $lines))."\r\n";
    }

    /**
     * @return list<string>
     */
    private function event(Meeting $meeting, bool $cancel): array
    {
        $meeting->loadMissing(['organizer', 'attendees.user']);

        $lines = [
            'BEGIN:VEVENT',
            'UID:'.$meeting->uid.'@taskora',
            'SEQUENCE:'.$meeting->sequence,
            'DTSTAMP:'.$this->utc(now()),
            'DTSTART:'.$this->utc($meeting->starts_at),
            'DTEND:'.$this->utc($meeting->ends_at),
            'SUMMARY:'.$this->text($meeting->title),
            'STATUS:'.($cancel ? 'CANCELLED' : 'CONFIRMED'),
            'ORGANIZER;CN='.$this->param($meeting->organizer->name).':mailto:'.$meeting->organizer->email,
        ];

        if ($meeting->description) {
            $lines[] = 'DESCRIPTION:'.$this->text($meeting->description);
        }

        $where = $meeting->location ?? $meeting->join_url;

        if ($where) {
            $lines[] = 'LOCATION:'.$this->text($where);
        }

        if ($meeting->join_url) {
            $lines[] = 'URL:'.$meeting->join_url;
        }

        foreach ($meeting->attendees as $attendee) {
            $lines[] = $this->attendee($attendee);
        }

        $lines[] = 'END:VEVENT';

        return $lines;
    }

    private function attendee(MeetingAttendee $attendee): string
    {
        return 'ATTENDEE;CN='.$this->param($attendee->displayName())
            .';ROLE=REQ-PARTICIPANT;PARTSTAT='.$attendee->response->partstat()
            .';RSVP=TRUE:mailto:'.$attendee->address();
    }

    private function utc(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format('Ymd\THis\Z');
    }

    /**
     * Escapes a TEXT value (RFC 5545, 3.3.11).
     */
    private function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $value);
    }

    /**
     * A parameter value, quoted, without characters that would break it.
     */
    private function param(string $value): string
    {
        return '"'.str_replace(['"', "\r", "\n"], '', $value).'"';
    }

    /**
     * Lines longer than 75 bytes are folded, without cutting a character
     * in half (Arabic is two bytes a letter).
     */
    private function fold(string $line): string
    {
        $out = '';
        $current = '';

        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > 74) {
                $out .= $current."\r\n ";
                $current = '';
            }

            $current .= $char;
        }

        return $out.$current;
    }
}
