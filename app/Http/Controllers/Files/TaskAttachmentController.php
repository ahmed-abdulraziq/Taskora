<?php

namespace App\Http\Controllers\Files;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Actions\UploadFile;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use App\Http\Requests\Files\FileRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Attachments on a task (T-115). They live in the file library, in a
 * folder named after the task inside the project's folder, with the
 * project's access.
 */
class TaskAttachmentController extends Controller
{
    public function store(Request $request, Company $company, Task $task, FolderRoots $roots, UploadFile $upload): RedirectResponse
    {
        Gate::authorize('update', $task);
        $request->validate(FileRules::upload());

        $folder = $roots->task($task);
        Gate::authorize('update', $folder);

        $count = 0;

        foreach ($request->file('files', []) as $uploaded) {
            $upload->handle($folder, $request->user(), $uploaded, $task->id);
            $count++;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('files.uploaded', $count, ['count' => $count])]);

        return back();
    }
}
