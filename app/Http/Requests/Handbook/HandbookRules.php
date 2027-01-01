<?php

namespace App\Http\Requests\Handbook;

use App\Domain\Handbook\Enums\PageKind;
use Illuminate\Validation\Rule;

/**
 * What a page can hold, for the web app and the API.
 */
class HandbookRules
{
    /**
     * @return array<string, mixed>
     */
    public static function page(): array
    {
        return [
            'kind' => ['required', Rule::enum(PageKind::class)],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:50000'],
            'section' => ['nullable', 'string', 'max:60'],
            'department_id' => ['nullable', 'integer'],
            'pinned' => ['nullable', 'boolean'],
            'confirm' => ['nullable', 'boolean'],
            'published' => ['nullable', 'boolean'],
            // Email whoever it's for when it comes out.
            'email' => ['nullable', 'boolean'],
            // Everyone reads it again after this change.
            'read_again' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function filter(): array
    {
        return ['kind' => ['nullable', Rule::enum(PageKind::class)], 'q' => ['nullable', 'string', 'max:100']];
    }
}
