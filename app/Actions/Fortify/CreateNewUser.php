<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * Sign-ups are limited per IP address (per minute and per hour) and,
     * when Turnstile keys are set, need a CAPTCHA.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $this->throttle();

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            // The terms and privacy policy (T-602).
            'terms' => ['accepted'],
            'cf-turnstile-response' => [new Turnstile],
        ], ['terms.accepted' => __('auth.terms_required')])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        return $user->recordTermsAccepted();
    }

    private function throttle(): void
    {
        $ip = (string) request()->ip();
        $limits = [
            'register:minute:'.$ip => [(int) config('taskora.rate_limits.register_per_minute'), 60],
            'register:hour:'.$ip => [(int) config('taskora.rate_limits.register_per_hour'), 3600],
        ];

        foreach ($limits as $key => [$max, $decay]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
                ]);
            }
        }

        foreach ($limits as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }
}
