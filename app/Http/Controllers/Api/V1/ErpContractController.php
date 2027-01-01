<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageContract;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Queries\ContractList;
use App\Domain\Erp\Queries\PayrollPresenter;
use App\Domain\Erp\Support\PayrollAccess;
use App\Domain\Erp\Support\People;
use App\Domain\Files\Support\PrivateUploads;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PayrollRules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Everyone's contracts and employee files, for whoever runs payroll.
 */
class ErpContractController extends Controller
{
    public function __construct(
        private CurrentCompany $current,
        private PayrollAccess $access,
        private ManageContract $manage,
        private ContractList $list,
        private PayrollPresenter $present,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->access->authorize();

        return response()->json(['data' => $this->list->all($request->user())]);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $this->access->authorize();

        return response()->json(['data' => $this->list->person($request->user(), $user->id)]);
    }

    public function store(Request $request, User $user, People $people): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $user->id);
        $person = $people->employees()->firstWhere('user_id', $user->id) ?? abort(404);
        $company = $this->current->get() ?? abort(404);

        return $this->answer($this->manage->create($company, $request->user(), $person, $request->validate(PayrollRules::contract())), 201);
    }

    public function update(Request $request, Contract $contract): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);

        return $this->answer($this->manage->update($contract, $request->user(), $request->validate(PayrollRules::contract())));
    }

    public function end(Request $request, Contract $contract): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);
        $data = $request->validate(PayrollRules::end());

        return $this->answer($this->manage->end($contract, $request->user(), $data['ends_on'], $data['reason'] ?? null));
    }

    public function destroy(Request $request, Contract $contract): Response
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);
        $this->manage->delete($contract, $request->user());

        return response()->noContent();
    }

    public function attach(Request $request, Contract $contract): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);

        return $this->answer($this->manage->attach($contract, $request->user(), $request->validate(PayrollRules::upload())['file']));
    }

    public function file(Request $request, Contract $contract, PrivateUploads $uploads): StreamedResponse
    {
        abort_unless($this->access->runs() || $contract->user_id === $request->user()->id, 403);

        return $uploads->response($contract->file_disk, $contract->file_path, $contract->file_name ?? 'contract', $contract->file_mime);
    }

    public function detach(Request $request, Contract $contract): Response
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);
        $this->manage->detach($contract, $request->user());

        return response()->noContent();
    }

    public function saveFile(Request $request, User $user): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $user->id);
        $this->list->person($request->user(), $user->id);
        $company = $this->current->get() ?? abort(404);
        $file = $this->manage->saveFile($company, $request->user(), $user->id, $request->validate(PayrollRules::employeeFile()));

        return response()->json(['data' => $this->present->employeeFile($file)]);
    }

    private function answer(Contract $contract, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->contract($contract)], $status);
    }
}
