<?php

namespace App\Domain\Files\Queries;

use App\Domain\Files\Models\FileActivity;
use App\Domain\Files\Models\Folder;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

/**
 * The company's file access log for admins (T-409): filter by person,
 * folder (with everything inside it), action and dates; export as CSV.
 */
class FileActivityLog
{
    /**
     * @param  array{user_id?: int|null, folder_id?: int|null, action?: string|null, from?: string|null, to?: string|null}  $filters
     * @return CursorPaginator<int, FileActivity>
     */
    public function page(array $filters, int $perPage = 50): CursorPaginator
    {
        return $this->query($filters)->with('user')->orderByDesc('id')->cursorPaginate($perPage);
    }

    /**
     * @param  array{user_id?: int|null, folder_id?: int|null, action?: string|null, from?: string|null, to?: string|null}  $filters
     * @return LazyCollection<int, array<int, mixed>>
     */
    public function csvRows(array $filters): LazyCollection
    {
        $header = LazyCollection::make([[
            __('files.csv.when'), __('files.csv.person'), __('files.csv.action'),
            __('files.csv.item'), __('files.csv.type'), __('files.csv.details'), __('files.csv.ip'),
        ]]);

        $rows = $this->query($filters)->with('user')->orderByDesc('id')->lazyById(500)->map(fn (FileActivity $a) => [
            (string) $a->created_at?->toDateTimeString(),
            $a->user->name ?? (string) $a->email,
            __('files.actions.'.$a->action->value),
            (string) $a->subject_name,
            __('files.types.'.$a->subject_type),
            $a->data ? (string) json_encode($a->data, JSON_UNESCAPED_UNICODE) : '',
            (string) $a->ip,
        ]);

        /** @var LazyCollection<int, array<int, mixed>> $all */
        $all = $header->concat($rows);

        return $all;
    }

    /**
     * @param  array{user_id?: int|null, folder_id?: int|null, action?: string|null, from?: string|null, to?: string|null}  $filters
     * @return Builder<FileActivity>
     */
    private function query(array $filters): Builder
    {
        $query = FileActivity::query();

        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (! empty($filters['folder_id']) && ($folder = Folder::withTrashed()->find($filters['folder_id']))) {
            $ids = Folder::withTrashed()->subtreeOf($folder)->pluck('id');
            $query->whereIn('folder_id', $ids);
        }

        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }

        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $query;
    }
}
