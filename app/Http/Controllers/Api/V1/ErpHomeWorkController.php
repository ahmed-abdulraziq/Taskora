<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageHomeWork;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\Erp\Queries\PeopleLists;
use App\Domain\Erp\Queries\PeoplePresenter;
use App\Domain\Erp\Support\People;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PeopleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Working from home: a person's own requests, and the ones they decide
 * on. With user_id, a manager writes one down for someone.
 */
class ErpHomeWorkController extends Controller
{
    public function __construct(private CurrentCompany $current, private People $people, private PeoplePresenter $present) {}

    public function index(Request $request, PeopleLists $lists): JsonResponse
    {
        return response()->json($lists->home($request->user(), $request->validate(PeopleRules::homeFilters())['view'] ?? 'mine'));
    }

    public function store(Request $request, ManageHomeWork $manage): JsonResponse
    {
        $data = $request->validate(PeopleRules::home());
        $user = $request->user();
        $personId = (int) ($data['user_id'] ?? $user->id);
        $home = $personId === $user->id
            ? $manage->request($this->company(), $user, $data)
            : $manage->record($this->company(), $this->people->employee($user, $personId)->user_id, $user, $data);

        return $this->answer($request, $home, 201);
    }

    public function approve(Request $request, HomeRequest $homeRequest, ManageHomeWork $manage): JsonResponse
    {
        abort_unless($this->people->canReview($request->user(), $homeRequest->user_id), 403);

        return $this->answer($request, $manage->approve($homeRequest, $request->user()));
    }

    public function reject(Request $request, HomeRequest $homeRequest, ManageHomeWork $manage): JsonResponse
    {
        abort_unless($this->people->canReview($request->user(), $homeRequest->user_id), 403);

        return $this->answer($request, $manage->reject($homeRequest, $request->user(), $request->validate(PeopleRules::note())['note']));
    }

    public function cancel(Request $request, HomeRequest $homeRequest, ManageHomeWork $manage): JsonResponse
    {
        abort_unless($homeRequest->user_id === $request->user()->id || $this->people->canReview($request->user(), $homeRequest->user_id), 403);

        return $this->answer($request, $manage->cancel($homeRequest, $request->user(), $request->validate(PeopleRules::note(false))['note'] ?? null));
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(404);
    }

    private function answer(Request $request, HomeRequest $home, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->home($home->load(['user', 'reviewer:id,name']), $request->user())], $status);
    }
}
