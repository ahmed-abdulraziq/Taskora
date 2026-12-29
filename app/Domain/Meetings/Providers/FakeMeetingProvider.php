<?php

namespace App\Domain\Meetings\Providers;

use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Models\MeetingConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * A stand-in online meeting service, for tests and for running Taskora
 * without a Microsoft or Google account (TASKORA_MEETINGS_FAKE=true). It
 * keeps what it was asked to do, and can be told to fail.
 */
class FakeMeetingProvider implements OnlineMeetingProvider
{
    public const SECRET_THAT_FAILS = 'wrong-secret';

    /** @var array<string, array{title: string, starts_at: string, ends_at: string, join_url: string}> */
    public array $meetings = [];

    /** @var list<string> */
    public array $cancelled = [];

    /** @var list<array{id: string, title: string, starts_at: string}> */
    public array $updated = [];

    /** @var array<string, list<AttendanceReport>> */
    public array $reports = [];

    /** @var list<OnlineMeeting> Meetings made outside Taskora, to link. */
    public array $existing = [];

    /** The reason the next call fails with, once. */
    public ?string $failNext = null;

    public string $organizerEmail = 'organizer@example.test';

    public function testConnection(MeetingConnection $connection): void
    {
        $this->maybeFail();

        if ($connection->client_secret === self::SECRET_THAT_FAILS || ! $connection->isConfigured()) {
            throw new ProviderException(ProviderException::CREDENTIALS, 'fake');
        }
    }

    public function forget(MeetingConnection $connection): void {}

    public function authorizationUrl(MeetingConnection $connection, string $state, string $redirectUri): string
    {
        // Straight back to Taskora, as if the admin had signed in.
        return $redirectUri.'?'.http_build_query(['code' => 'fake-code', 'state' => $state]);
    }

    public function connectOrganizer(MeetingConnection $connection, string $code, string $redirectUri): OrganizerAccount
    {
        $this->maybeFail();

        return new OrganizerAccount('fake-organizer', $this->organizerEmail, 'Fake Organizer', 'fake-refresh-'.Str::random(8));
    }

    public function createMeeting(MeetingConnection $connection, MeetingDetails $details): OnlineMeeting
    {
        $this->maybeFail();
        $this->needsOrganizer($connection);

        $id = 'fake-'.Str::lower(Str::random(12));
        $link = $connection->provider === MeetingProvider::GoogleMeet
            ? 'https://meet.google.com/'.$this->letters(3).'-'.$this->letters(4).'-'.$this->letters(3)
            : 'https://teams.microsoft.com/l/meetup-join/'.$id;
        $this->meetings[$id] = [
            'title' => $details->title,
            'starts_at' => $details->startsAt->utc()->toIso8601String(),
            'ends_at' => $details->endsAt->utc()->toIso8601String(),
            'join_url' => $link,
        ];

        return new OnlineMeeting($id, $link, $details->title, $details->startsAt, $details->endsAt);
    }

    public function updateMeeting(MeetingConnection $connection, string $externalId, MeetingDetails $details): void
    {
        $this->maybeFail();
        $this->needsOrganizer($connection);

        $this->updated[] = ['id' => $externalId, 'title' => $details->title, 'starts_at' => $details->startsAt->utc()->toIso8601String()];

        if (isset($this->meetings[$externalId])) {
            $this->meetings[$externalId]['title'] = $details->title;
            $this->meetings[$externalId]['starts_at'] = $details->startsAt->utc()->toIso8601String();
            $this->meetings[$externalId]['ends_at'] = $details->endsAt->utc()->toIso8601String();
        }
    }

    public function cancelMeeting(MeetingConnection $connection, string $externalId): void
    {
        $this->maybeFail();
        $this->needsOrganizer($connection);

        $this->cancelled[] = $externalId;
        unset($this->meetings[$externalId]);
    }

    public function findMeetings(MeetingConnection $connection, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->maybeFail();

        return array_values(array_filter(
            $this->existing,
            fn (OnlineMeeting $m) => $m->startsAt === null || ($m->startsAt >= $from && $m->startsAt <= $to),
        ));
    }

    public function meetingForJoinUrl(MeetingConnection $connection, string $joinUrl): ?OnlineMeeting
    {
        $this->maybeFail();

        foreach ($this->existing as $meeting) {
            if ($meeting->joinUrl === $joinUrl) {
                return $meeting;
            }
        }

        foreach ($this->meetings as $id => $meeting) {
            if ($meeting['join_url'] === $joinUrl) {
                return new OnlineMeeting($id, $joinUrl, $meeting['title']);
            }
        }

        return null;
    }

    public function attendance(MeetingConnection $connection, string $externalId): array
    {
        $this->maybeFail();

        return $this->reports[$externalId] ?? [];
    }

    private function letters(int $count): string
    {
        return implode('', array_map(fn () => chr(random_int(97, 122)), range(1, $count)));
    }

    private function needsOrganizer(MeetingConnection $connection): void
    {
        if (! $connection->organizerConnected()) {
            throw new ProviderException(ProviderException::ORGANIZER, 'fake');
        }
    }

    private function maybeFail(): void
    {
        if ($this->failNext !== null) {
            $reason = $this->failNext;
            $this->failNext = null;

            throw new ProviderException($reason, 'fake');
        }
    }
}
