<?php

namespace App\Http\Requests\Market;

use App\Domain\Erp\Support\Erp;
use App\Domain\Market\Enums\ReportReason;
use App\Domain\Market\Enums\ReportSubject;
use App\Domain\Market\Enums\Specialty;
use App\Domain\Market\Enums\VerifyKind;
use App\Domain\Market\Support\Market;
use App\Domain\Market\Support\Skills;
use Illuminate\Validation\Rule;

/**
 * Rules of the marketplace's forms, on both sides.
 */
class MarketRules
{
    private const AMOUNT = ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:99999999'];

    /**
     * @return array<string, mixed>
     */
    public static function profile(): array
    {
        return [
            'headline' => ['required', 'string', 'max:120'],
            'specialty' => ['required', Rule::enum(Specialty::class)],
            ...self::skills(),
            'bio' => ['required', 'string', 'max:5000'],
            'city' => ['nullable', 'string', 'max:100'],
            'works' => ['array', 'max:12'],
            'works.*.title' => ['required', 'string', 'max:120'],
            'works.*.text' => ['nullable', 'string', 'max:1000'],
            'works.*.url' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'published' => ['required', 'boolean'],
            'available' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function verification(): array
    {
        return [
            'kind' => ['required', Rule::enum(VerifyKind::class)],
            'number' => ['required', 'string', 'min:4', 'max:60', 'regex:/^[\p{L}\p{N}\-\/ ]+$/u'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function project(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:10000'],
            'specialty' => ['required', Rule::enum(Specialty::class)],
            ...self::skills(),
            'budget_min' => self::AMOUNT,
            'budget_max' => [...self::AMOUNT, 'gte:budget_min'],
            'currency' => ['required', Rule::in(Erp::CURRENCIES)],
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'closes_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:+90 days'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function offer(): array
    {
        return [
            'amount' => self::AMOUNT,
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'message' => ['required', 'string', 'min:20', 'max:5000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function message(): array
    {
        return ['body' => ['nullable', 'required_without:file', 'string', 'max:5000'], 'file' => self::file()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function agreement(): array
    {
        return [
            'amount' => self::AMOUNT,
            'deliverables' => ['required', 'string', 'max:5000'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:+2 years'],
            // None for a project of its own.
            'project_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function reason(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function delivery(): array
    {
        return ['note' => ['required', 'string', 'max:5000'], 'file' => self::file()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function response(): array
    {
        return ['accepted' => ['required', 'boolean'], 'note' => ['nullable', 'required_if:accepted,false,0', 'string', 'max:5000']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function review(): array
    {
        return ['rating' => ['required', 'integer', 'min:1', 'max:5'], 'body' => ['nullable', 'string', 'max:2000']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function report(): array
    {
        return [
            'subject' => ['required', Rule::enum(ReportSubject::class)],
            'id' => ['required', 'integer'],
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'body' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function filter(): array
    {
        return ['q' => ['nullable', 'string', 'max:100'], 'specialty' => ['nullable', Rule::enum(Specialty::class)]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function skills(): array
    {
        return ['skills' => ['array', 'max:'.Skills::MAX], 'skills.*' => ['required', 'string', 'max:40']];
    }

    /**
     * @return list<string>
     */
    private static function file(): array
    {
        $types = implode(',', Market::FILES);

        return ['nullable', 'file', 'mimes:'.$types, 'extensions:'.$types, 'max:'.(Market::MAX_FILE_MB * 1024)];
    }
}
