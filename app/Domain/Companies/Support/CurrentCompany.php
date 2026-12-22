<?php

namespace App\Domain\Companies\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;

/**
 * The company the current request (or job) works in.
 *
 * Bound as a scoped singleton, so it resets between requests and queued
 * jobs. The SetCurrentCompany middleware fills it from the URL slug (web)
 * or the X-Company header (API); models that use BelongsToCompany read it
 * to scope every query.
 *
 * Web and API requests run "closed" (H7): there, a company-owned model
 * read with no company picked finds nothing, so a page outside a company
 * can't list every company's rows by mistake. Code that means to look
 * across companies says so with withoutGlobalScope(CompanyScope::class).
 */
class CurrentCompany
{
    private ?Company $company = null;

    private ?Membership $membership = null;

    private bool $closed = false;

    public function set(Company $company, ?Membership $membership = null): void
    {
        $this->company = $company;
        $this->membership = $membership;
    }

    public function clear(): void
    {
        $this->company = null;
        $this->membership = null;
    }

    public function get(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company ? (int) $this->company->id : null;
    }

    public function membership(): ?Membership
    {
        return $this->membership;
    }

    public function check(): bool
    {
        return $this->company !== null;
    }

    /**
     * Whether reads with no company picked find nothing (H7), as they do
     * in web and API requests.
     */
    public function closed(): bool
    {
        return $this->closed;
    }

    public function close(bool $closed = true): void
    {
        $this->closed = $closed;
    }

    public function can(CompanyPermission $permission): bool
    {
        return $this->membership?->can($permission) ?? false;
    }

    /**
     * Run a callback inside another company, then restore the previous one.
     * Queued jobs use this through the ScopedToCompany job middleware.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(Company $company, callable $callback): mixed
    {
        [$previous, $previousMembership] = [$this->company, $this->membership];

        $this->set($company);

        try {
            return $callback();
        } finally {
            $this->company = $previous;
            $this->membership = $previousMembership;
        }
    }
}
