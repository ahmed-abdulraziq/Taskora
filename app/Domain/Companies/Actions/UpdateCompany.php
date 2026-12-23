<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\JoinPolicy;
use App\Domain\Companies\Models\Company;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Saves the company profile: name, logo, domain, time zone, work week...
 * Changing the domain clears its verification, its DNS token and who may
 * join by it (T-119).
 */
class UpdateCompany
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Company $company, array $data): Company
    {
        $fields = Arr::only($data, ['name', 'domain', 'industry', 'size', 'country', 'timezone', 'locale', 'work_week', 'week_starts_on']);

        if (array_key_exists('domain', $fields)) {
            $fields['domain'] = is_string($fields['domain']) && $fields['domain'] !== '' ? Str::lower($fields['domain']) : null;

            if ($fields['domain'] !== $company->domain) {
                $company->forceFill([
                    'domain_verified_at' => null,
                    'verified_domain' => null,
                    'domain_token' => null,
                    'join_policy' => JoinPolicy::Off->value,
                ]);
            }
        }

        $company->fill($fields);

        if (($logo = $data['logo'] ?? null) instanceof UploadedFile) {
            if ($company->logo_path) {
                Storage::disk('public')->delete($company->logo_path);
            }

            $company->logo_path = $company->storeLogo($logo);
        } elseif (! empty($data['remove_logo']) && $company->logo_path) {
            Storage::disk('public')->delete($company->logo_path);
            $company->logo_path = null;
        }

        $company->save();

        return $company;
    }
}
