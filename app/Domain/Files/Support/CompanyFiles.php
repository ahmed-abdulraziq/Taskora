<?php

namespace App\Domain\Files\Support;

use App\Domain\Files\Models\StorageConnection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Every stored file of a company, whichever table points at it: the file
 * manager's versions, expense receipts, signed contracts and CVs.
 */
class CompanyFiles
{
    /** Table => its columns for the disk, path, size, name and type. */
    private const TABLES = [
        'file_versions' => ['disk' => 'disk', 'path' => 'path', 'size' => 'size', 'name' => null, 'mime' => 'mime_type'],
        'erp_expenses' => ['disk' => 'receipt_disk', 'path' => 'receipt_path', 'size' => 'receipt_size', 'name' => 'receipt_name', 'mime' => 'receipt_mime'],
        'erp_contracts' => ['disk' => 'file_disk', 'path' => 'file_path', 'size' => 'file_size', 'name' => 'file_name', 'mime' => 'file_mime'],
        'job_applications' => ['disk' => 'cv_disk', 'path' => 'cv_path', 'size' => 'cv_size', 'name' => 'cv_name', 'mime' => 'cv_mime'],
    ];

    /**
     * How many files, and how many bytes, are on each disk. A restored
     * version shares its bytes with the one it came from.
     *
     * @return array<string, array{files: int, bytes: int}>
     */
    public function byDisk(int $companyId): array
    {
        $disks = [];

        foreach (array_keys(self::TABLES) as $table) {
            $columns = self::TABLES[$table];
            $rows = $this->stored($table, $companyId)
                ->groupBy($columns['disk'])
                ->selectRaw("{$columns['disk']} as disk, count(*) as files, sum({$columns['size']}) as bytes")
                ->get();

            foreach ($rows as $row) {
                $so_far = $disks[$row->disk] ?? ['files' => 0, 'bytes' => 0];
                $disks[$row->disk] = ['files' => $so_far['files'] + (int) $row->files, 'bytes' => $so_far['bytes'] + (int) $row->bytes];
            }
        }

        return $disks;
    }

    public function countOn(int $companyId, string $disk): int
    {
        return $this->byDisk($companyId)[$disk]['files'] ?? 0;
    }

    /**
     * One file that isn't on the given disk yet, or null when all are.
     *
     * @param  array<string, list<int>>  $skip  row ids to leave out, by table
     * @return array{table: string, id: int, disk: string, path: string, size: int, name: string, mime: string|null}|null
     */
    public function nextElsewhere(int $companyId, string $disk, array $skip = []): ?array
    {
        foreach (self::TABLES as $table => $columns) {
            $row = $this->stored($table, $companyId)
                ->where($columns['disk'], '!=', $disk)
                ->whereNotIn('id', $skip[$table] ?? [])
                ->orderBy('id')
                ->first();

            if ($row) {
                $name = $columns['name'] !== null
                    ? $row->{$columns['name']}
                    : DB::table('files')->where('company_id', $companyId)->where('id', $row->file_id)->value('name');

                return [
                    'table' => $table,
                    'id' => (int) $row->id,
                    'disk' => (string) $row->{$columns['disk']},
                    'path' => (string) $row->{$columns['path']},
                    'size' => (int) $row->{$columns['size']},
                    'name' => (string) ($name ?? 'file'),
                    'mime' => $row->{$columns['mime']},
                ];
            }
        }

        return null;
    }

    /**
     * Points every row that uses a stored file at its new place.
     *
     * @return int how many rows, 0 when the file was deleted meanwhile
     */
    public function moved(int $companyId, string $table, string $fromDisk, string $fromPath, string $disk, string $path): int
    {
        $columns = self::TABLES[$table];

        return DB::table($table)
            ->where('company_id', $companyId)
            ->where($columns['disk'], $fromDisk)
            ->where($columns['path'], $fromPath)
            ->update([$columns['disk'] => $disk, $columns['path'] => $path]);
    }

    /**
     * Bytes in the company's own storage, which would need room on the
     * platform to come back.
     */
    public function bytesOutside(int $companyId): int
    {
        $bytes = 0;

        foreach ($this->byDisk($companyId) as $disk => $use) {
            $bytes += StorageConnection::isCompanyDisk((string) $disk) ? $use['bytes'] : 0;
        }

        return $bytes;
    }

    private function stored(string $table, int $companyId): Builder
    {
        return DB::table($table)
            ->where('company_id', $companyId)
            ->whereNotNull(self::TABLES[$table]['path'])
            ->when($table === 'file_versions', fn (Builder $q) => $q->whereNull('copy_of_id'));
    }
}
