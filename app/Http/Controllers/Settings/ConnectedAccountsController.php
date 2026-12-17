<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Actions\UnlinkSocialAccount;
use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Exceptions\SocialSignInException;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConnectedAccountsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $linked = $user->socialAccounts()->get()->keyBy(fn ($a) => $a->provider->value);

        return Inertia::render('settings/connected-accounts', [
            'providers' => array_map(fn (SocialProvider $p) => [
                'key' => $p->value,
                'label' => $p->label(),
                'enabled' => $p->isEnabled(),
                'linked' => $linked->has($p->value),
                'email' => $linked->get($p->value)?->email,
            ], SocialProvider::cases()),
            'hasPassword' => $user->hasPassword(),
        ]);
    }

    public function destroy(Request $request, SocialProvider $provider, UnlinkSocialAccount $unlink): RedirectResponse
    {
        try {
            $unlink->handle($request->user(), $provider);
        } catch (SocialSignInException $e) {
            return back()->withErrors(['social' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('identity.unlinked', ['provider' => $provider->label()])]);

        return back();
    }
}
