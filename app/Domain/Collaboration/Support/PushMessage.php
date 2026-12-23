<?php

namespace App\Domain\Collaboration\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Actions\RemindMeetings;
use App\Models\User;

/**
 * What a phone shows for a notification, in its person's language, with
 * the ids the app needs to open the right screen in the right company.
 */
class PushMessage
{
    /** What the app opens; everything else in the data stays on the server. */
    private const TARGET = ['task_id', 'project_key', 'number', 'meeting_id', 'conversation_id'];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> without the phone it is for
     */
    public static function for(User $user, string $type, array $data): array
    {
        $locale = $user->locale ?? (string) config('app.locale');
        $company = Company::query()->whereKey($data['company_id'] ?? null)->first();

        [$title, $body] = match ($type) {
            'chat.message' => [
                ($data['room'] ?? null) ? ($data['from'] ?? '').' · '.$data['room'] : (string) ($data['from'] ?? ''),
                ($data['preview'] ?? '') !== '' ? $data['preview'] : __('collaboration.push.sent_files', [], $locale),
            ],
            'meeting.reminder' => [
                $data['title'] ?? '',
                __('collaboration.push.meeting_reminder', ['minutes' => RemindMeetings::MINUTES_BEFORE], $locale),
            ],
            default => [$company->name ?? config('app.name'), NotificationText::line($type, $data, $locale)],
        };

        // Firebase only carries text in the data.
        $target = array_map(strval(...), array_filter([
            'type' => $type,
            'company' => $company?->slug,
            ...array_intersect_key($data, array_flip(self::TARGET)),
        ], fn ($value) => $value !== null));

        return [
            'notification' => ['title' => (string) $title, 'body' => (string) $body],
            'data' => $target,
            'android' => [
                'priority' => 'HIGH',
                'notification' => ['channel_id' => $type === 'chat.message' ? 'chat' : 'default', 'sound' => 'default'],
            ],
            'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
        ];
    }
}
