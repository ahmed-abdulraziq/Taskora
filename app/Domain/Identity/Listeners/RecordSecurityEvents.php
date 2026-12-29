<?php

namespace App\Domain\Identity\Listeners;

use App\Domain\Identity\Enums\SecurityEventType;
use App\Domain\Identity\Models\SecurityEvent;
use App\Domain\Identity\Support\SignInMethod;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\SessionGuard;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Fortify;

/**
 * Writes down sign-ins, failed ones, lockouts, password resets and
 * two-factor changes as they happen (H10). Device tokens and password
 * changes in Settings are recorded where they're made.
 */
class RecordSecurityEvents
{
    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'signedIn',
            Failed::class => 'failed',
            Lockout::class => 'lockedOut',
            PasswordReset::class => 'passwordReset',
            TwoFactorAuthenticationConfirmed::class => 'twoFactorEnabled',
            TwoFactorAuthenticationDisabled::class => 'twoFactorDisabled',
            TwoFactorAuthenticationFailed::class => 'twoFactorFailed',
        ];
    }

    public function signedIn(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        // Signed in again by the "remember me" cookie, not by typing anything.
        $guard = Auth::guard($event->guard);
        $remembered = $guard instanceof SessionGuard && $guard->viaRemember();

        SecurityEvent::record(SecurityEventType::SignedIn, $event->user, $remembered ? ['remembered' => true] : []);

        // Which way they came in, for companies that require one (T-121).
        if ($event->guard === 'web') {
            SignInMethod::signedIn(request(), $event->user, $remembered);
        }
    }

    public function failed(Failed $event): void
    {
        $email = $event->credentials[Fortify::username()] ?? null;

        SecurityEvent::record(
            SecurityEventType::SignInFailed,
            $event->user instanceof User ? $event->user : null,
            email: is_string($email) ? $email : null,
        );
    }

    public function lockedOut(Lockout $event): void
    {
        $email = $event->request->input(Fortify::username());
        $email = is_string($email) ? $email : null;
        $user = $email !== null ? User::query()->where('email', $email)->first() : null;

        SecurityEvent::record(SecurityEventType::LockedOut, $user, email: $email);
    }

    public function passwordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            SecurityEvent::record(SecurityEventType::PasswordReset, $event->user);
        }
    }

    public function twoFactorEnabled(TwoFactorAuthenticationConfirmed $event): void
    {
        SecurityEvent::record(SecurityEventType::TwoFactorEnabled, $event->user);
    }

    public function twoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        SecurityEvent::record(SecurityEventType::TwoFactorDisabled, $event->user);
    }

    public function twoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        SecurityEvent::record(SecurityEventType::SignInFailed, $event->user, ['step' => 'two_factor']);
    }
}
