<?php

namespace App\Http\Middleware;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Support\Erp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The ERP's pages don't exist for a company that didn't turn it on, nor
 * for its Guests. What each member does inside is checked per action.
 */
class EnsureErpEnabled
{
    public function __construct(private CurrentCompany $current, private Erp $erp) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->erp->visibleTo($this->current->membership()) && $this->erp->enabled(), 404);

        return $next($request);
    }
}
