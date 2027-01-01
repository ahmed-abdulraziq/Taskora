<?php

namespace App\Http\Controllers\Clients;

use App\Domain\Clients\Models\ClientPage;
use App\Domain\Clients\Queries\ClientPagePresenter;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A client's page, from its link: the token is the key, no account
 * needed.
 */
class SharedClientPageController extends Controller
{
    public function show(Request $request, string $token, CurrentCompany $current): Response
    {
        $page = ClientPage::withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();
        abort_if(! $page, 404);
        $company = Company::query()->find($page->company_id);
        abort_if(! $company || $company->suspended_at !== null, 410);
        $fromCompany = $request->user() && $company->activeMembershipFor($request->user());

        $shown = $current->runAs($company, function () use ($page, $fromCompany) {
            abort_if($page->client->isArchived(), 410);

            if (! $fromCompany && ($page->viewed_at === null || $page->viewed_at->lessThan(now()->subHour()))) {
                $page->forceFill(['viewed_at' => now()])->saveQuietly();
            }

            return app(ClientPagePresenter::class)->page($page);
        });

        return Inertia::render('clients/shared', [
            'company' => ['name' => $company->name, 'logo_url' => $company->logo_url],
            'page' => $shown,
        ]);
    }
}
