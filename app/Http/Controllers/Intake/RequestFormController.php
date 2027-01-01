<?php

namespace App\Http\Controllers\Intake;

use App\Domain\Companies\Models\Company;
use App\Domain\Intake\Actions\ManageRequestForm;
use App\Domain\Intake\Models\FormEntry;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Intake\Queries\FormPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Intake\IntakeRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company's public forms and what came in, for whoever manages its
 * clients.
 */
class RequestFormController extends Controller
{
    public function index(Request $request, Company $company, FormPresenter $present): Response
    {
        Gate::authorize('manageClients', $company);

        return Inertia::render('forms/index', ['forms' => $present->list(), 'options' => $present->options($request->user())]);
    }

    public function store(Request $request, Company $company, ManageRequestForm $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);
        $form = $manage->create($company, $request->user(), $request->validate(IntakeRules::form()));

        return redirect()->route('forms.show', ['company' => $company, 'requestForm' => $form->id]);
    }

    public function show(Request $request, Company $company, RequestForm $requestForm, FormPresenter $present): Response
    {
        Gate::authorize('manageClients', $company);

        return Inertia::render('forms/show', [
            'form' => $present->form($requestForm),
            'entries' => $present->entries($requestForm, $request->user()),
            'options' => $present->options($request->user()),
        ]);
    }

    public function update(Request $request, Company $company, RequestForm $requestForm, ManageRequestForm $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);
        $manage->update($requestForm, $request->user(), $request->validate(IntakeRules::form()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('intake.saved')]);

        return back();
    }

    public function destroy(Company $company, RequestForm $requestForm, ManageRequestForm $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);
        $manage->delete($requestForm);

        return redirect()->route('forms.index', $company);
    }

    public function destroyEntry(Company $company, RequestForm $requestForm, FormEntry $entry, ManageRequestForm $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);
        $manage->deleteEntry($entry);

        return back();
    }
}
