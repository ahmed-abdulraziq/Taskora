<?php

namespace App\Http\Middleware;

use App\Domain\Companies\Support\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs every web and API request "closed" (H7): until a company is picked
 * (SetCurrentCompany), queries on company-owned models find nothing,
 * unless the code opts out with withoutGlobalScope(CompanyScope::class).
 * Console commands and queued jobs pick their company with runAs().
 */
class CloseCompanyScope
{
    public function __construct(private CurrentCompany $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->current->close();

        try {
            return $next($request);
        } finally {
            $this->current->close(false);
        }
    }
}
