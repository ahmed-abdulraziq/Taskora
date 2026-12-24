<?php

namespace App\Http\Requests\Erp;

use App\Domain\Erp\Enums\LeadSource;
use App\Domain\Erp\Enums\LeadStage;
use Illuminate\Validation\Rule;

/**
 * Validation shared by the web and API lead controllers.
 */
class LeadRules
{
    /**
     * @return array<string, mixed>
     */
    public static function lead(bool $creating = true): array
    {
        return [
            // As long as a client's name can be: it becomes one.
            'name' => [$creating ? 'required' : 'sometimes', 'required', 'string', 'max:120'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'source' => ['sometimes', 'nullable', Rule::enum(LeadSource::class)],
            'value' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'owner_id' => ['sometimes', 'nullable', 'integer'],
            'next_step' => ['sometimes', 'nullable', 'string', 'max:200'],
            'next_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1900'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function stage(): array
    {
        return [
            'stage' => ['required', Rule::enum(LeadStage::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function note(): array
    {
        return ['body' => ['required', 'string', 'max:2000']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function filters(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'owner_id' => ['nullable', 'integer'],
            'stage' => ['nullable', Rule::enum(LeadStage::class)],
        ];
    }
}
