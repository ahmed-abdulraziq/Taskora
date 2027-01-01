<?php

namespace App\Http\Requests\Assets;

use Illuminate\Validation\Rule;

/**
 * What the company owns and lends, for the web app and the API.
 */
class AssetRules
{
    /**
     * @return array<string, mixed>
     */
    public static function asset(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:60'],
            'serial' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function give(): array
    {
        return [
            'user_id' => ['required', 'integer'],
            'given_on' => ['required', 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:given_on'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function due(): array
    {
        return ['due_on' => ['present', 'nullable', 'date_format:Y-m-d']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function takeBack(): array
    {
        return ['returned_on' => ['required', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:500']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function retire(): array
    {
        return ['retired' => ['required', 'boolean']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function filter(): array
    {
        return [
            'view' => ['nullable', Rule::in(['mine', 'all'])],
            'state' => ['nullable', Rule::in(['held', 'free', 'overdue', 'retired'])],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }
}
