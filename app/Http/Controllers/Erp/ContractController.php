<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageContract;
use App\Domain\Erp\Enums\LeavingReason;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Queries\ContractList;
use App\Domain\Erp\Queries\PayrollPresenter;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\PayrollAccess;
use App\Domain\Erp\Support\People;
use App\Domain\Files\Support\PrivateUploads;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PayrollRules;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Everyone's contracts and what paying them takes, for whoever runs
 * payroll. A person sees their own with their payslips.
 */
class ContractController extends Controller
{
    public function __construct(
        private PayrollAccess $access,
        private ManageContract $manage,
        private ContractList $list,
        private PayrollPresenter $present,
        private CompanyCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $this->access->authorize();

        return Inertia::render('erp/contracts/index', ['people' => $this->list->all($request->user())]);
    }

    public function show(Request $request, Company $company, User $user, Erp $erp): Response
    {
        $this->access->authorize();
        $settings = $erp->settings($company);

        return Inertia::render('erp/contracts/show', [
            ...$this->list->person($request->user(), $user->id),
            'currency' => $settings->currency,
            'country' => $settings->payroll_country,
            'insurances' => $this->present->insurances($settings),
            'reasons' => array_map(fn (LeavingReason $reason) => $reason->value, LeavingReason::of($settings->payroll_country)),
            'today' => $this->calendar->today()->toDateString(),
        ]);
    }

    public function store(Request $request, Company $company, User $user, People $people): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $user->id);
        $person = $people->employees()->firstWhere('user_id', $user->id) ?? abort(404);
        $this->manage->create($company, $request->user(), $person, $request->validate(PayrollRules::contract()));

        return $this->done('contract_saved');
    }

    public function update(Request $request, Company $company, Contract $contract): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);
        $this->manage->update($contract, $request->user(), $request->validate(PayrollRules::contract()));

        return $this->done('contract_saved');
    }

    public function end(Request $request, Company $company, Contract $contract): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);
        $data = $request->validate(PayrollRules::end());
        $this->manage->end($contract, $request->user(), $data['ends_on'], $data['reason'] ?? null);

        return $this->done('contract_ended');
    }

    public function destroy(Request $request, Company $company, Contract $contract): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);
        $this->manage->delete($contract, $request->user());

        return $this->done('contract_deleted');
    }

    public function attach(Request $request, Company $company, Contract $contract): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);
        $this->manage->attach($contract, $request->user(), $request->validate(PayrollRules::upload())['file']);

        return $this->done('saved');
    }

    /** The signed copy, which its person opens too. */
    public function file(Request $request, Company $company, Contract $contract, PrivateUploads $uploads): StreamedResponse
    {
        abort_unless($this->access->runs() || $contract->user_id === $request->user()->id, 403);

        return $uploads->response($contract->file_disk, $contract->file_path, $contract->file_name ?? 'contract', $contract->file_mime);
    }

    public function detach(Request $request, Company $company, Contract $contract): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);
        $this->manage->detach($contract, $request->user());

        return $this->done('saved');
    }

    public function saveFile(Request $request, Company $company, User $user): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $user->id);
        $this->list->person($request->user(), $user->id);
        $this->manage->saveFile($company, $request->user(), $user->id, $request->validate(PayrollRules::employeeFile()));

        return $this->done('saved');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.payroll.'.$message)]);

        return back();
    }
}
