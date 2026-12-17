<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * /dashboard: open the company the user last worked in, or send them to
     * create or join one.
     */
    public function redirect(Request $request): RedirectResponse
    {
        $company = $request->user()->defaultCompany();

        return $company
            ? redirect()->route('company.dashboard', $company)
            : redirect()->route('onboarding');
    }

    public function show(): Response
    {
        return Inertia::render('dashboard');
    }
}
