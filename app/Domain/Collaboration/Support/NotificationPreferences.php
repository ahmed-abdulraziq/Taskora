<?php

namespace App\Domain\Collaboration\Support;

use App\Models\User;

/**
 * Which notifications someone gets, in the app and by email (T-403). Each
 * kind is on by default, except emails about repositories: a busy one would
 * send them all day. Email needs the in-app one: the email is a digest of
 * what is still unread a few minutes later.
 */
class NotificationPreferences
{
    public const ASSIGNED = 'assigned';

    public const MENTIONED = 'mentioned';

    public const DUE_SOON = 'due_soon';

    public const MEETING = 'meeting';

    /** Something happened in a GitHub repository linked to the project. */
    public const REPOSITORY = 'repository';

    public const KINDS = [self::ASSIGNED, self::MENTIONED, self::DUE_SOON, self::MEETING, self::REPOSITORY];

    /** Meeting invitations always come by email, with the calendar file. */
    public const WITH_EMAIL = [self::ASSIGNED, self::MENTIONED, self::DUE_SOON, self::REPOSITORY];

    /** Emailed only to those who ask for it. */
    private const EMAIL_OFF = [self::REPOSITORY];

    /**
     * @return array<string, array{app: bool, mail: bool}>
     */
    public function for(User $user): array
    {
        $saved = is_array($user->notification_preferences) ? $user->notification_preferences : [];
        $preferences = [];

        foreach (self::KINDS as $kind) {
            $app = (bool) ($saved[$kind]['app'] ?? true);
            $preferences[$kind] = [
                'app' => $app,
                'mail' => $app && in_array($kind, self::WITH_EMAIL, true) && (bool) ($saved[$kind]['mail'] ?? ! in_array($kind, self::EMAIL_OFF, true)),
            ];
        }

        return $preferences;
    }

    public function inApp(User $user, string $kind): bool
    {
        return $this->for($user)[$kind]['app'] ?? false;
    }

    public function byEmail(User $user, string $kind): bool
    {
        return $this->for($user)[$kind]['mail'] ?? false;
    }

    /**
     * @param  array<string, mixed>  $input  kind => {app, mail}
     */
    public function save(User $user, array $input): void
    {
        $preferences = [];

        foreach (self::KINDS as $kind) {
            $value = is_array($input[$kind] ?? null) ? $input[$kind] : [];
            $app = (bool) ($value['app'] ?? false);
            $preferences[$kind] = [
                'app' => $app,
                'mail' => $app && in_array($kind, self::WITH_EMAIL, true) && (bool) ($value['mail'] ?? false),
            ];
        }

        $user->forceFill(['notification_preferences' => $preferences])->save();
    }
}
