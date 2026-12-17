<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CompanySlug;
use App\Domain\Companies\Support\UsageLimits;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registers a new company. Whoever registers it becomes its Owner.
 */
class CreateCompany
{
    public function __construct(private UsageLimits $limits) {}

    /**
     * @param  array<string, mixed>  $data  Validated input: name, and optionally slug, domain, timezone, locale, industry, size, country, logo
     */
    public function handle(User $owner, array $data): Company
    {
        if (! $owner->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['name' => __('companies.verify_email_first')]);
        }

        $this->limits->ensureCanCreateCompany($owner);

        $name = (string) $data['name'];
        $text = fn (string $key): ?string => is_string($data[$key] ?? null) && $data[$key] !== '' ? $data[$key] : null;
        $slug = $text('slug') ?? CompanySlug::generate($name);

        return DB::transaction(function () use ($owner, $data, $name, $slug, $text) {
            $company = Company::create([
                'name' => $name,
                'slug' => $slug,
                'domain' => $text('domain'),
                'industry' => $text('industry'),
                'size' => $text('size'),
                'country' => $text('country'),
                'timezone' => $text('timezone') ?? 'Africa/Cairo',
                'locale' => $text('locale') ?? ($owner->locale ?? app()->getLocale()),
                // Sunday to Thursday, the most common work week in Egypt and the Gulf.
                'work_week' => [7, 1, 2, 3, 4],
                'created_by' => $owner->id,
            ]);

            if (($logo = $data['logo'] ?? null) instanceof UploadedFile) {
                $company->forceFill(['logo_path' => $company->storeLogo($logo)])->save();
            }

            $company->memberships()->create([
                'user_id' => $owner->id,
                'role' => CompanyRole::Owner,
                'status' => MemberStatus::Active,
                'joined_at' => now(),
            ]);

            $owner->forceFill(['current_company_id' => $company->id])->save();

            return $company;
        });
    }
}
