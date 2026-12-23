<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\DnsTxtLookup;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Proves a company owns its email domain (T-119): the company adds a TXT
 * record holding its token to the domain's DNS, then asks Taskora to look.
 * A domain anyone can sign up on (gmail.com, outlook.com) is refused, and
 * a domain verified by one company can't be verified by another.
 */
class VerifyCompanyDomain
{
    public function __construct(private DnsTxtLookup $dns) {}

    /**
     * The TXT record the company should add, made on first use.
     */
    public function record(Company $company): string
    {
        if (! $company->domain_token) {
            $company->forceFill(['domain_token' => Str::lower(Str::random(32))])->save();
        }

        return ((string) config('taskora.domains.txt_prefix')).$company->domain_token;
    }

    public static function isPublic(string $domain): bool
    {
        /** @var list<string> $public */
        $public = config('taskora.domains.public', []);

        return in_array(Str::lower($domain), $public, true);
    }

    public static function domainOf(string $email): string
    {
        return Str::lower(Str::afterLast($email, '@'));
    }

    public function verify(Company $company, User $actor): Company
    {
        $domain = Str::lower((string) $company->domain);

        if ($domain === '') {
            throw ValidationException::withMessages(['domain' => __('companies.security.errors.no_domain')]);
        }

        if (self::isPublic($domain)) {
            throw ValidationException::withMessages(['domain' => __('companies.security.errors.public_domain', ['domain' => $domain])]);
        }

        $taken = Company::query()
            ->where('verified_domain', $domain)
            ->whereKeyNot($company->id)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['domain' => __('companies.security.errors.domain_taken', ['domain' => $domain])]);
        }

        $expected = $this->record($company);

        if (! in_array($expected, $this->dns->records($domain), true)) {
            throw ValidationException::withMessages(['domain' => __('companies.security.errors.record_missing', ['domain' => $domain])]);
        }

        $company->forceFill([
            'verified_domain' => $domain,
            'domain_verified_at' => now(),
        ])->save();

        AuditLog::record($actor, 'company.domain_verified', $company, ['domain' => $domain]);

        return $company;
    }
}
