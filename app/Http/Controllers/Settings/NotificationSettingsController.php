<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Collaboration\Support\NotificationPreferences;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Which notifications someone gets, in the app and by email (T-403).
 */
class NotificationSettingsController extends Controller
{
    public function edit(Request $request, NotificationPreferences $preferences): Response
    {
        return Inertia::render('settings/notifications', [
            'preferences' => $preferences->for($request->user()),
            'withEmail' => NotificationPreferences::WITH_EMAIL,
        ]);
    }

    public function update(Request $request, NotificationPreferences $preferences): RedirectResponse
    {
        $rules = [];

        foreach (NotificationPreferences::KINDS as $kind) {
            $rules[$kind] = ['required', 'array'];
            $rules[$kind.'.app'] = ['required', 'boolean'];
            $rules[$kind.'.mail'] = ['required', 'boolean'];
        }

        $preferences->save($request->user(), $request->validate($rules));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('collaboration.preferences_saved')]);

        return back();
    }
}
