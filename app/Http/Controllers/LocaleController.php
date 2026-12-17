<?php

namespace App\Http\Controllers;

use App\Domain\Shared\Actions\UpdateUserLocale;
use App\Domain\Shared\Enums\Locale;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    /**
     * Switch the interface language, for guests (cookie) and users (saved).
     */
    public function update(Request $request, UpdateUserLocale $updateUserLocale): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', Rule::enum(Locale::class)],
        ]);

        $locale = Locale::from($validated['locale']);

        if ($request->user()) {
            $updateUserLocale->handle($request->user(), $locale);
        }

        return back()->withCookie(cookie()->forever(SetLocale::COOKIE, $locale->value));
    }
}
