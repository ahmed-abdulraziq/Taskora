<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\PayrollScheme;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\PayrollRate;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\PayrollDefaults;
use App\Domain\Erp\Support\PayRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How payroll is worked out: the country it follows, what a day away
 * costs, and the dated insurance and tax rates. Changing a rate takes away
 * the note that an accountant checked them.
 *
 * Payslips keep the amounts they were approved with.
 */
class ManagePayrollRates
{
    public function __construct(private Erp $erp) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function settings(Company $company, User $actor, array $data): ErpSettings
    {
        return DB::transaction(function () use ($company, $actor, $data) {
            $settings = $this->erp->settings($company);
            $settings->fill([
                'payroll_country' => $data['country'] ?? null,
                'payroll_day_basis' => $data['day_basis'],
                'payroll_deducts_absence' => $data['deducts_absence'],
            ]);
            $changed = array_keys($settings->getDirty());

            if (in_array('payroll_country', $changed, true)) {
                $settings->forceFill(['pay_rules' => PayRules::defaults($settings->payroll_country), 'rates_reviewer' => null, 'rates_reviewed_at' => null]);
            }

            $settings->save();
            PayrollDefaults::add($company->id, (string) $settings->payroll_country);

            if ($changed !== []) {
                AuditLog::record($actor, 'erp.settings_updated', $settings, ['fields' => $changed]);
            }

            return $settings;
        });
    }

    /**
     * How overtime and the end of service are worked out.
     *
     * @param  array<string, mixed>  $data
     */
    public function rules(Company $company, User $actor, array $data): ErpSettings
    {
        $service = $data['service'];
        $this->assertRising($service['bands'] ?? [], 'to', 'service.bands', last: true);
        $this->assertRising($service['resigned'] ?? [], 'years', 'service.resigned', last: false);
        $settings = $this->erp->settings($company);
        $settings->fill(['pay_rules' => [
            'overtime' => array_map(strval(...), $data['overtime']),
            'service' => [
                'award' => (bool) $service['award'],
                'base' => $service['base'],
                'bands' => array_map(fn (array $band) => ['to' => isset($band['to']) ? (string) $band['to'] : null, 'months' => (string) $band['months']], array_values($service['bands'] ?? [])),
                'resigned' => array_map(fn (array $step) => ['years' => (string) $step['years'], 'percent' => (string) $step['percent'], 'over' => (bool) ($step['over'] ?? false)], array_values($service['resigned'] ?? [])),
                'long_term' => isset($service['long_term']) ? (string) $service['long_term'] : null,
            ],
        ]]);

        if ($settings->isDirty()) {
            $settings->forceFill(['rates_reviewer' => null, 'rates_reviewed_at' => null])->save();
            AuditLog::record($actor, 'erp.settings_updated', $settings, ['fields' => ['pay_rules']]);
        }

        return $settings;
    }

    /**
     * The company as its bank knows it, for the wages file.
     *
     * @param  array<string, mixed>  $data
     */
    public function wagesFile(Company $company, User $actor, array $data): ErpSettings
    {
        $settings = $this->erp->settings($company);
        $settings->fill(['wages_file' => ['bank' => $data['bank'], 'account' => ManageContract::plainIban($data['account']), 'establishment' => $data['establishment'], 'labor_id' => $data['labor_id']]])->save();
        AuditLog::record($actor, 'erp.settings_updated', $settings, ['fields' => ['wages_file']]);

        return $settings;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  bool  $last  the last one, and only it, has no end
     */
    private function assertRising(array $rows, string $key, string $field, bool $last): void
    {
        $before = '0';

        foreach (array_values($rows) as $i => $row) {
            $end = $last && $i === count($rows) - 1;

            if ($end !== ! isset($row[$key]) || (isset($row[$key]) && Money::compare($row[$key], $before) <= 0)) {
                throw ValidationException::withMessages([$field => __('erp.errors.'.($last ? 'tax_bands' : 'steps_order'))]);
            }

            $before = $row[$key] ?? $before;
        }
    }

    /**
     * Adds a rate, or replaces the one that begins on the same day.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Company $company, User $actor, array $data): PayrollRate
    {
        $scheme = PayrollScheme::from($data['scheme']);
        $clean = $scheme->isTax() ? $this->tax($data) : $this->insurance($scheme, $data);

        return DB::transaction(function () use ($company, $actor, $data, $scheme, $clean) {
            $rate = PayrollRate::query()->where('scheme', $scheme)->where('effective_from', '>=', $data['effective_from'])
                ->orderBy('effective_from')->first();

            if ($rate?->effective_from->toDateString() !== $data['effective_from']) {
                $rate = new PayrollRate(['company_id' => $company->id, 'scheme' => $scheme, 'effective_from' => $data['effective_from']]);
            }

            $rate->fill(['data' => $clean])->save();
            $this->unreview($company);
            AuditLog::record($actor, 'erp.payroll_rate_saved', $rate, $this->details($rate));

            return $rate;
        });
    }

    public function delete(Company $company, PayrollRate $rate, User $actor): void
    {
        DB::transaction(function () use ($company, $rate, $actor) {
            $rate->delete();
            $this->unreview($company);
            AuditLog::record($actor, 'erp.payroll_rate_removed', null, $this->details($rate));
        });
    }

    public function review(Company $company, User $actor, string $reviewer): ErpSettings
    {
        $settings = $this->erp->settings($company);
        $settings->forceFill(['rates_reviewer' => $reviewer, 'rates_reviewed_at' => now()])->save();
        AuditLog::record($actor, 'erp.payroll_rates_reviewed', $settings, ['name' => $reviewer]);

        return $settings;
    }

    private function unreview(Company $company): void
    {
        $this->erp->settings($company)->forceFill(['rates_reviewer' => null, 'rates_reviewed_at' => null])->save();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function insurance(PayrollScheme $scheme, array $data): array
    {
        if (isset($data['min'], $data['max']) && Money::compare($data['min'], $data['max']) > 0) {
            throw ValidationException::withMessages(['max' => __('erp.errors.rate_limits')]);
        }

        // How each country counts wages and part months isn't a rate.
        $fixed = array_values(PayrollDefaults::rates($scheme))[0];

        return [
            'employee' => (string) $data['employee'],
            'employer' => (string) $data['employer'],
            'min' => isset($data['min']) ? (string) $data['min'] : null,
            'max' => isset($data['max']) ? (string) $data['max'] : null,
            'base' => $fixed['base'],
            'partial' => $fixed['partial'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function tax(array $data): array
    {
        $bands = array_values($data['brackets']);
        $before = '0';

        foreach ($bands as $i => $band) {
            $isLast = $i === count($bands) - 1;

            // Each ends past the one before, and only the last has no end.
            if ($isLast !== ! isset($band['to']) || (isset($band['to']) && Money::compare($band['to'], $before) <= 0)) {
                throw ValidationException::withMessages(['brackets' => __('erp.errors.tax_bands')]);
            }

            $before = $band['to'] ?? $before;
        }

        return [
            'exemption' => (string) $data['exemption'],
            'levy' => (string) $data['levy'],
            'brackets' => array_map(fn (array $band) => ['to' => isset($band['to']) ? (string) $band['to'] : null, 'percent' => (string) $band['percent']], $bands),
            'floors' => array_map(fn (array $step) => ['over' => (string) $step['over'], 'percent' => (string) $step['percent']], array_values($data['floors'] ?? [])),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function details(PayrollRate $rate): array
    {
        return ['name' => __('erp.schemes.'.$rate->scheme->value), 'from' => $rate->effective_from->toDateString()];
    }
}
