<?php

namespace App\Models;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Identity\Models\SocialAccount;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $avatar_url
 * @property string|null $locale
 * @property int|null $current_company_id
 * @property Carbon|null $anonymized_at When the account was deleted (H16)
 * @property array<string, mixed>|null $notification_preferences Which notifications they get (T-403)
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $last_sign_in_via password, google or microsoft (T-121)
 * @property Carbon|null $terms_accepted_at When they accepted the terms and privacy policy (T-602)
 * @property string|null $terms_version Which version they accepted
 * @property Carbon|null $deletes_at When the account they asked to delete is erased (T-603)
 * @property Carbon|null $super_admin_at May open the platform admin panel (T-605); set from the command line only
 * @property Carbon|null $suspended_at Suspended by a platform admin: can't sign in
 * @property string|null $suspension_reason
 * @property Carbon|null $last_active_at Within the hour
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Membership> $memberships
 * @property-read Collection<int, SocialAccount> $socialAccounts
 * @property-read Company|null $currentCompany
 */
#[Fillable(['name', 'email', 'password', 'avatar_url'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'notification_preferences'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'current_company_id' => 'integer',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'deletes_at' => 'datetime',
            'super_admin_at' => 'datetime',
            'suspended_at' => 'datetime',
            'last_active_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * The companies this user is an active member of.
     *
     * @return BelongsToMany<Company, $this, Membership, 'membership'>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_user')
            ->using(Membership::class)
            ->as('membership')
            ->withPivot(['id', 'role', 'custom_role_id', 'status', 'job_title', 'department_id', 'manager_id', 'joined_at'])
            ->wherePivot('status', MemberStatus::Active->value)
            ->withTimestamps();
    }

    /**
     * The company the user last worked in, used when they open /dashboard.
     *
     * @return BelongsTo<Company, $this>
     */
    public function currentCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'current_company_id');
    }

    /**
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /**
     * Notes that they accepted the current terms and privacy policy (T-602).
     */
    public function recordTermsAccepted(): static
    {
        $this->forceFill([
            'terms_accepted_at' => now(),
            'terms_version' => (string) config('taskora.legal.version'),
        ])->save();

        return $this;
    }

    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /**
     * Whether they asked to delete the account and it waits out its grace
     * period (T-603).
     */
    public function isLeaving(): bool
    {
        return $this->deletes_at !== null && $this->anonymized_at === null;
    }

    /**
     * Whether they may open the platform admin panel (T-605). The panel
     * also needs two-factor sign-in.
     */
    public function isSuperAdmin(): bool
    {
        return $this->super_admin_at !== null && $this->anonymized_at === null;
    }

    /**
     * No email goes to an account being deleted, or already deleted.
     */
    public function routeNotificationForMail(): ?string
    {
        return $this->deletes_at === null && $this->anonymized_at === null ? $this->email : null;
    }

    /**
     * The company to open by default: the last one used, or the first one
     * the user is still an active member of.
     */
    public function defaultCompany(): ?Company
    {
        if ($this->current_company_id) {
            $current = $this->companies()->whereKey($this->current_company_id)->first();

            if ($current) {
                return $current;
            }
        }

        return $this->companies()->orderBy('company_user.created_at')->first();
    }
}
