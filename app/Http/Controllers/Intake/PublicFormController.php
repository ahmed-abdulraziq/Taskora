<?php

namespace App\Http\Controllers\Intake;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Intake\Actions\SubmitForm;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Intake\Queries\FormPresenter;
use App\Domain\Intake\Support\FormAccess;
use App\Domain\Intake\Support\Questions;
use App\Domain\Shared\Support\SpamGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Intake\IntakeRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A company's form, for anyone with its link, on its own page or inside
 * the company's site. It answers in JSON and needs no session: a browser
 * keeps no cookies for a page inside another site.
 */
class PublicFormController extends Controller
{
    public function __construct(private CurrentCompany $current, private FormAccess $access) {}

    public function show(Request $request, string $token, FormPresenter $present): Response
    {
        [$form, $company] = $this->resolve($token);

        return Inertia::render('forms/public', [
            'token' => $token,
            'company' => ['name' => $company->name, 'logo_url' => $company->logo_url],
            'form' => $this->current->runAs($company, fn () => $this->access->takesAnswers($form) ? $present->publicForm($form) : null),
            'opened' => SpamGuard::stamp(),
            'embedded' => $request->boolean('embed'),
        ]);
    }

    public function store(Request $request, string $token, SubmitForm $submit): JsonResponse
    {
        [$form, $company] = $this->resolve($token);
        $data = $request->validate(IntakeRules::answers($form), [], Questions::names($form->questions));

        $this->current->runAs($company, function () use ($request, $company, $form, $data, $submit) {
            abort_unless($this->access->takesAnswers($form), 410, __('intake.errors.closed'));

            if (! SpamGuard::isRobot($request)) {
                $submit->handle($company, $form, $data);
            }
        });

        return response()->json(['message' => $form->thanks ?: __('intake.thanks')], 201);
    }

    /**
     * @return array{0: RequestForm, 1: Company}
     */
    private function resolve(string $token): array
    {
        $form = RequestForm::withoutGlobalScopes()->where('token', $token)->first();
        abort_if(! $form, 404);
        $company = Company::query()->find($form->company_id);
        abort_if(! $company || $company->suspended_at !== null, 410);
        $form->setRelation('project', $this->current->runAs($company, fn () => $form->project()->first()));

        return [$form, $company];
    }
}
