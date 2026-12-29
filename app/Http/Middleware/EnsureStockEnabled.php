<?php

namespace App\Http\Middleware;

use App\Domain\Erp\Support\Erp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Purchasing and stock are there only for a company that sells products
 * and turned them on, and for whoever runs them.
 */
class EnsureStockEnabled
{
    public function __construct(private Erp $erp) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->erp->settings()->uses_stock, 404);
        abort_unless($this->erp->stock(), 403);

        return $next($request);
    }
}
