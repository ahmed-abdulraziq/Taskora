<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use Illuminate\Support\Facades\DB;

/**
 * What a company's people part starts with: a few leave types and a ready
 * role for whoever runs it. The days are a starting point by country, for
 * the company to check against its contracts and the law.
 */
class PeopleDefaults
{
    /** Article 117: 30 days in full, 60 at three quarters and 30 unpaid. */
    public const SAUDI_SICK = [['days' => 30, 'percent' => '100'], ['days' => 60, 'percent' => '75'], ['days' => 30, 'percent' => '0']];

    public static function add(int $companyId, string $country, string $locale): void
    {
        $now = now();
        $type = fn (string $key, array $data): int => (int) DB::table('erp_leave_types')->insertGetId([
            'company_id' => $companyId,
            'name' => __('erp.leave_types.'.$key, locale: $locale),
            'paid' => true,
            'yearly_days' => null,
            'created_at' => $now,
            'updated_at' => $now,
            ...$data,
        ]);

        $annual = $type('annual', ['yearly_days' => 21]);

        // Egypt's casual leave, which comes off the annual one.
        if (strtoupper($country) === 'EG') {
            $type('casual', ['yearly_days' => 7, 'parent_id' => $annual]);
        }

        // Its steps count every day, so days off inside it count too.
        $type('sick', strtoupper($country) === 'SA' ? ['pay_steps' => json_encode(self::SAUDI_SICK), 'counts_weekends' => true] : []);
        $type('unpaid', ['paid' => false]);

        $name = __('erp.people_role.name', locale: $locale);

        if (! DB::table('company_roles')->where('company_id', $companyId)->where('name', $name)->exists()) {
            DB::table('company_roles')->insert([
                'company_id' => $companyId,
                'name' => $name,
                'description' => __('erp.people_role.description', locale: $locale),
                'permissions' => json_encode([CompanyPermission::ErpPeople->value]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
