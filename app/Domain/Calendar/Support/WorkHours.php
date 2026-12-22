<?php

namespace App\Domain\Calendar\Support;

use App\Domain\Companies\Models\Company;

/**
 * A company's working day (T-302), kept in companies.settings['work_hours']:
 * when it starts and ends, and an optional break. The Timeline's day view
 * spans these hours and shades the break.
 */
class WorkHours
{
    public const KEY = 'work_hours';

    public const DEFAULTS = ['start' => '09:00', 'end' => '17:00', 'break_start' => null, 'break_end' => null];

    /** HH:MM on a 24-hour clock. */
    public const PATTERN = '/^([01]\d|2[0-3]):[0-5]\d$/';

    /**
     * @return array{start: string, end: string, break_start: string|null, break_end: string|null}
     */
    public function for(Company $company): array
    {
        /** @var array<string, mixed> $saved */
        $saved = (array) (($company->settings ?? [])[self::KEY] ?? []);
        $time = fn (string $key): ?string => is_string($saved[$key] ?? null) && preg_match(self::PATTERN, $saved[$key]) ? $saved[$key] : null;

        $start = $time('start') ?? self::DEFAULTS['start'];
        $end = $time('end') ?? self::DEFAULTS['end'];

        if ($end <= $start) {
            [$start, $end] = [self::DEFAULTS['start'], self::DEFAULTS['end']];
        }

        $breakStart = $time('break_start');
        $breakEnd = $time('break_end');

        if (! $breakStart || ! $breakEnd || $breakEnd <= $breakStart) {
            [$breakStart, $breakEnd] = [null, null];
        }

        return ['start' => $start, 'end' => $end, 'break_start' => $breakStart, 'break_end' => $breakEnd];
    }

    /**
     * @param  array{start?: string|null, end?: string|null, break_start?: string|null, break_end?: string|null}  $hours
     */
    public function save(Company $company, array $hours): void
    {
        $company->settings = [...($company->settings ?? []), self::KEY => [
            'start' => $hours['start'] ?? self::DEFAULTS['start'],
            'end' => $hours['end'] ?? self::DEFAULTS['end'],
            'break_start' => $hours['break_start'] ?? null,
            'break_end' => $hours['break_end'] ?? null,
        ]];
    }

    /**
     * Validation rules for the company settings form.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'work_hours' => ['sometimes', 'array'],
            'work_hours.start' => ['required_with:work_hours', 'regex:'.self::PATTERN],
            'work_hours.end' => ['required_with:work_hours', 'regex:'.self::PATTERN, 'after:work_hours.start'],
            'work_hours.break_start' => ['nullable', 'regex:'.self::PATTERN, 'required_with:work_hours.break_end'],
            'work_hours.break_end' => ['nullable', 'regex:'.self::PATTERN, 'required_with:work_hours.break_start', 'after:work_hours.break_start'],
        ];
    }
}
