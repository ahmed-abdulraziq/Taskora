<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Models\Department;
use App\Domain\Files\Actions\FileLifecycle;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a department. Its sub-departments move up to its parent and its
 * members simply have no department until someone sets one. Its folder
 * moves into Company files.
 */
class DeleteDepartment
{
    public function __construct(private FileLifecycle $files) {}

    public function handle(Department $department): void
    {
        $this->files->departmentDeleted($department);

        DB::transaction(function () use ($department) {
            Department::query()
                ->where('parent_id', $department->id)
                ->update(['parent_id' => $department->parent_id]);

            $department->delete();
        });
    }
}
