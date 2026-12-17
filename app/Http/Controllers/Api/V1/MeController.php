<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Actions\UpdateUserLocale;
use App\Domain\Shared\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeController extends Controller
{
    /**
     * The signed-in user.
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Save the user's interface language.
     */
    public function updateLocale(Request $request, UpdateUserLocale $updateUserLocale): UserResource
    {
        $validated = $request->validate([
            'locale' => ['required', Rule::enum(Locale::class)],
        ]);

        return new UserResource(
            $updateUserLocale->handle($request->user(), Locale::from($validated['locale'])),
        );
    }
}
