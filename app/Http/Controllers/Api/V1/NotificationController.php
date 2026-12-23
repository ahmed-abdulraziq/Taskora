<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Queries\NotificationCenter;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The bell for the mobile app (T-403): the person's notifications in the
 * current company, newest first.
 */
class NotificationController extends Controller
{
    public function __construct(private CurrentCompany $current, private NotificationCenter $center) {}

    /**
     * A page of notifications; before=<id> for older ones (`next` of the
     * page before), with how many are unread.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['before' => ['nullable', 'uuid']]);
        $page = $this->center->page($request->user(), $this->company(), $data['before'] ?? null);

        return response()->json([
            'data' => $page['items'],
            'next' => $page['next'],
            'unread' => $this->center->unread($request->user(), $this->company()),
        ]);
    }

    /**
     * Mark one as read.
     */
    public function read(Request $request, string $notification): Response
    {
        abort_if($this->center->open($request->user(), $this->company(), $notification) === null, 404);

        return response()->noContent();
    }

    public function readAll(Request $request): Response
    {
        $this->center->readAll($request->user(), $this->company());

        return response()->noContent();
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(404);
    }
}
