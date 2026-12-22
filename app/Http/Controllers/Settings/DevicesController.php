<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Enums\SecurityEventType;
use App\Domain\Identity\Models\SecurityEvent;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Settings > Devices (H2): the API tokens the mobile app and integrations
 * signed in with, and a way to sign any of them out.
 */
class DevicesController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/devices', [
            'devices' => self::list($request->user()),
        ]);
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $found = $request->user()->tokens()->whereKey($token)->firstOrFail();
        $found->delete();
        SecurityEvent::record(SecurityEventType::TokenRevoked, $request->user(), ['device' => $found->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('identity.device_signed_out')]);

        return back();
    }

    public function destroyAll(Request $request): RedirectResponse
    {
        if ($request->user()->tokens()->delete() > 0) {
            SecurityEvent::record(SecurityEventType::TokenRevoked, $request->user(), ['all' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('identity.devices_signed_out')]);

        return back();
    }

    /**
     * @return array<int, array{id: int, name: string, last_used_at: string|null, created_at: string|null, expires_at: string|null, current: bool}>
     */
    public static function list(User $user, ?int $currentId = null): array
    {
        $minutes = config('sanctum.expiration');

        return $user->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (PersonalAccessToken $token) use ($minutes, $currentId) {
                $expires = $token->expires_at
                    ?? ($minutes && $token->created_at ? $token->created_at->copy()->addMinutes((int) $minutes) : null);

                return [
                    'id' => (int) $token->id,
                    'name' => $token->name,
                    'last_used_at' => $token->last_used_at?->toIso8601String(),
                    'created_at' => $token->created_at?->toIso8601String(),
                    'expires_at' => $expires?->toIso8601String(),
                    'current' => $currentId !== null && (int) $token->id === $currentId,
                ];
            })
            ->values()
            ->all();
    }
}
