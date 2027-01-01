<?php

namespace App\Http\Requests\Performance;

use App\Domain\Performance\Enums\ReviewLevel;
use Illuminate\Validation\Rule;

/**
 * What a review can hold, for the web app and the API.
 */
class ReviewRules
{
    /**
     * @return array<string, mixed>
     */
    public static function months(): array
    {
        return ['from' => ['required', 'date_format:Y-m'], 'to' => ['required', 'date_format:Y-m']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function words(): array
    {
        $words = ['nullable', 'string', 'max:5000'];

        return ['level' => ['nullable', Rule::enum(ReviewLevel::class)], 'strengths' => $words, 'improve' => $words, 'goals' => $words];
    }

    /**
     * @return array<string, mixed>
     */
    public static function reply(): array
    {
        return ['reply' => ['nullable', 'string', 'max:5000']];
    }
}
