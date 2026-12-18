<?php

namespace App\Domain\Files\Support;

use App\Domain\Companies\Models\Company;

/**
 * Company-wide file settings, kept in companies.settings. For now one:
 * whether files may be shared with people outside the company through
 * a link (T-408). On by default; an Admin can turn it off.
 */
class FileSettings
{
    public const EXTERNAL_SHARING = 'files_external_sharing';

    public static function externalSharing(Company $company): bool
    {
        return (bool) ($company->settings[self::EXTERNAL_SHARING] ?? true);
    }

    public static function setExternalSharing(Company $company, bool $on): void
    {
        $company->settings = [...($company->settings ?? []), self::EXTERNAL_SHARING => $on];
        $company->save();
    }
}
