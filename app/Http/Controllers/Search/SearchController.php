<?php

namespace App\Http\Controllers\Search;

use App\Domain\Companies\Models\Company;
use App\Domain\Search\Queries\GlobalSearch;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The search box's results, as the person types.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request, Company $company, GlobalSearch $search): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return response()->json(['results' => $search->for($request->user(), (string) ($data['q'] ?? ''))]);
    }
}
