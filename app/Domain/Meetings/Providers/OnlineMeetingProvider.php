<?php

namespace App\Domain\Meetings\Providers;

use App\Domain\Meetings\Models\MeetingConnection;
use Carbon\CarbonImmutable;

/**
 * An online meeting service a company connects with its own account
 * (Microsoft Teams, Google Meet). Every call takes the company's
 * connection, so no two companies ever share an account or a token.
 *
 * Calls throw ProviderException with a reason the screens can show; they
 * never put the company's secret or tokens in a message.
 */
interface OnlineMeetingProvider
{
    /**
     * Checks the app's details by asking the service for a token.
     */
    public function testConnection(MeetingConnection $connection): void;

    /**
     * Drops any token kept for the connection, after its details or its
     * organizer change.
     */
    public function forget(MeetingConnection $connection): void;

    /**
     * Where to send an admin to sign in with the organizer account.
     */
    public function authorizationUrl(MeetingConnection $connection, string $state, string $redirectUri): string;

    /**
     * Trades the code the sign-in came back with for the organizer's
     * account and a refresh token.
     */
    public function connectOrganizer(MeetingConnection $connection, string $code, string $redirectUri): OrganizerAccount;

    public function createMeeting(MeetingConnection $connection, MeetingDetails $details): OnlineMeeting;

    /**
     * Moves or renames the online meeting. Services whose links carry no
     * time (Google Meet) have nothing to do.
     */
    public function updateMeeting(MeetingConnection $connection, string $externalId, MeetingDetails $details): void;

    /**
     * Deletes the online meeting, where the service can.
     */
    public function cancelMeeting(MeetingConnection $connection, string $externalId): void;

    /**
     * The organizer's online meetings between two times, to link one.
     *
     * @return list<OnlineMeeting>
     */
    public function findMeetings(MeetingConnection $connection, CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * The online meeting a pasted join link belongs to, if the organizer
     * account can see it.
     */
    public function meetingForJoinUrl(MeetingConnection $connection, string $joinUrl): ?OnlineMeeting;

    /**
     * Who attended, one entry per time the meeting ran (a repeating
     * meeting runs many times on one link). Empty while no report exists.
     *
     * @return list<AttendanceReport>
     */
    public function attendance(MeetingConnection $connection, string $externalId): array;
}
