<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Support\FirebasePush;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Identity\Actions\RegisterPushDevice;
use App\Domain\Identity\Models\PushDevice;
use App\Domain\Shared\Actions\UpdateUserLocale;
use App\Domain\Shared\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    /**
     * Where to push this phone's notifications (T-705). Send it after each
     * sign-in and whenever it changes: `token` is the app's Firebase
     * installation id.
     */
    public function savePushDevice(Request $request, RegisterPushDevice $register): Response
    {
        /** @var array{token: string, platform: string} $data */
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200', 'regex:'.FirebasePush::TOKEN],
            'platform' => ['required', Rule::in(['android', 'ios'])],
        ]);

        $register->handle($request->user(), $request->user()->currentAccessToken(), $data['token'], $data['platform']);

        return response()->noContent();
    }

    /**
     * Stop pushing to this phone, and stay signed in.
     */
    public function removePushDevice(Request $request): Response
    {
        PushDevice::query()->where('personal_access_token_id', $request->user()->currentAccessToken()->getKey())->delete();

        return response()->noContent();
    }

    /**
     * Delete the account (T-603), confirmed with the `password`, or with
     * the account's `email` when it has no password (Google or Microsoft
     * sign-in). It closes now and is erased after the grace period; signing
     * in on the web before then keeps it.
     */
    public function destroy(Request $request, DeleteAccount $delete): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->password !== null) {
            $given = $request->validate(['password' => ['required', 'string']])['password'];

            if (! Hash::check($given, $user->password)) {
                throw ValidationException::withMessages(['password' => __('validation.current_password')]);
            }
        } else {
            $given = $request->validate(['email' => ['required', 'string']])['email'];

            if (Str::lower(trim($given)) !== Str::lower($user->email)) {
                throw ValidationException::withMessages(['email' => __('validation.in', ['attribute' => __('validation.attributes.email')])]);
            }
        }

        return response()->json(['data' => ['deletes_at' => $delete->schedule($user)->toIso8601String()]]);
    }
}
