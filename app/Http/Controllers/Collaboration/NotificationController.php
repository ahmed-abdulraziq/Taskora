<?php

namespace App\Http\Controllers\Collaboration;

use App\Domain\Collaboration\Queries\NotificationCenter;
use App\Domain\Companies\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The notifications page and the bell's actions (T-403).
 */
class NotificationController extends Controller
{
    public function index(Request $request, Company $company, NotificationCenter $center): Response
    {
        $before = $request->query('before');

        return Inertia::render('notifications/index', [
            'notifications' => $center->page($request->user(), $company, is_string($before) ? $before : null),
        ]);
    }

    /**
     * Marks the notification read and goes where it points.
     */
    public function open(Request $request, Company $company, string $notification, NotificationCenter $center): RedirectResponse
    {
        $url = $center->open($request->user(), $company, $notification);

        abort_if($url === null, 404);

        return redirect($url);
    }

    public function readAll(Request $request, Company $company, NotificationCenter $center): RedirectResponse
    {
        $center->readAll($request->user(), $company);

        return back();
    }
}
