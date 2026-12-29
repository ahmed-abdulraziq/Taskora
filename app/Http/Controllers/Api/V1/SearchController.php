<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Search\Queries\GlobalSearch;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    /**
     * Searches tasks, projects, clients, people, meetings, files, quotes
     * and statements: up to five of each kind, only what the person can
     * open. `kind` is task, project, client, person, meeting, file, quote
     * or statement; `ref` is a task's reference, a project's key or a
     * document's number.
     */
    public function __invoke(Request $request, GlobalSearch $search): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:'.GlobalSearch::MIN_LENGTH, 'max:100']]);

        return response()->json(['data' => $search->for($request->user(), $data['q'])]);
    }
}
