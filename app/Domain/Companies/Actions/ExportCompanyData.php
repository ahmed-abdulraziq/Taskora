<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Files\Support\FileStorage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File as Disk;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;
use ZipArchive;

/**
 * Packs a company's data into a ZIP for its Owner (H16): every table it
 * owns as JSON, the people those rows point at, and its files in their
 * folders.
 *
 * Left out, as the Owner can't open them in the app either: chat (direct
 * messages and private rooms belong to the people in them), everyone's My
 * files, and restricted folders and files. Secrets such as share-link
 * tokens never leave.
 */
class ExportCompanyData
{
    /** Company tables, written as they are. */
    private const TABLES = [
        'company_user', 'departments', 'teams', 'invitations', 'projects', 'task_statuses', 'labels', 'task_fields', 'milestones', 'sprints', 'tasks', 'task_repeats', 'project_budgets', 'project_templates', 'sprint_snapshots',
        'time_entries', 'timesheets', 'meeting_series', 'meetings', 'meeting_attendees', 'meeting_agenda_items',
        'meeting_action_items', 'meeting_summaries', 'comments', 'activities', 'audit_logs',
        'clients', 'client_pages', 'erp_settings', 'erp_items', 'erp_bill_rates', 'erp_cost_rates', 'erp_leads', 'erp_lead_notes', 'request_forms', 'form_entries', 'job_openings', 'job_applications', 'job_application_notes', 'market_projects', 'market_offers', 'market_messages', 'market_agreements', 'market_deliveries', 'market_reviews', 'request_types', 'staff_requests', 'company_pages', 'company_page_reads', 'company_assets', 'asset_custodies', 'performance_reviews', 'erp_statement_repeats', 'erp_documents', 'erp_document_lines',
        'erp_billed_entries', 'erp_payments', 'erp_expenses',
        'erp_leave_types', 'erp_leave_allowances', 'erp_leave_requests', 'erp_leave_days', 'erp_attendance', 'erp_work_places', 'erp_attendance_devices', 'erp_home_requests', 'erp_advances', 'erp_advance_repayments',
        'erp_payroll_rates', 'erp_employee_files', 'erp_contracts', 'erp_payrolls', 'erp_payslips', 'erp_payslip_lines', 'erp_settlements',
        'erp_suppliers', 'erp_purchases', 'erp_purchase_lines', 'erp_purchase_payments', 'erp_stock_movements',
    ];

    /** Link tables: [their key, the company table it points at]. */
    private const LINKS = [
        'team_user' => ['team_id', 'teams'],
        'project_user' => ['project_id', 'projects'],
        'project_team' => ['project_id', 'projects'],
        'task_user' => ['task_id', 'tasks'],
        'label_task' => ['task_id', 'tasks'],
        'task_dependencies' => ['task_id', 'tasks'],
        'comment_mentions' => ['comment_id', 'comments'],
        'comment_files' => ['comment_id', 'comments'],
    ];

    /** Columns never exported. */
    private const SECRET = ['transcript', 'token', 'token_hash', 'password', 'remember_token'];

    /** Columns kept encrypted, written so the Owner can read them. */
    private const ENCRYPTED = ['erp_employee_files' => ['id_number', 'iban']];

    /** Columns that hold a person's id, so people.json can name them. */
    private const PEOPLE = [
        'owner_id', 'set_by',
        'user_id', 'reviewer_id', 'created_by', 'organizer_id', 'assignee_id', 'reviewed_by', 'lead_user_id',
        'head_user_id', 'invited_by', 'manager_id', 'uploaded_by', 'running_user_id', 'issued_by', 'edited_by', 'approved_by', 'paid_by', 'freelancer_id', 'author_id',
    ];

    /** @var array<int, true> */
    private array $people = [];

    /** @var array<int|string, stdClass> the company's folders, by id */
    private array $folders = [];

    /** @var array<int, string|null> each folder's path in the ZIP, once worked out */
    private array $folderPaths = [];

    /** @var array<int|string, mixed> department names, by id */
    private array $departments = [];

    /** @var array<int|string, mixed> project names, by id */
    private array $projects = [];

    private string $companyName = '';

    public function __construct(private FileStorage $storage) {}

    /**
     * @return string where the ZIP is on the files disk
     */
    public function handle(Company $company): string
    {
        $this->people = [];
        $work = storage_path('app/private/export-'.Str::uuid());
        $zipPath = $work.'.zip';
        Disk::ensureDirectoryExists($work);
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not start the export archive.');
        }

        try {
            $zip->addFromString('README.txt', $this->readme($company));
            $zip->addFromString('company.json', $this->json($company->only([
                'id', 'name', 'slug', 'domain', 'industry', 'size', 'country', 'timezone', 'locale',
                'work_week', 'week_starts_on', 'settings', 'created_at',
            ])));

            foreach (self::TABLES as $table) {
                $this->addRows($zip, $work, $table, DB::table($table)->where('company_id', $company->id)
                    // A review's draft is only its writer's.
                    ->when($table === 'performance_reviews', fn ($q) => $q->whereNotNull('shared_at'))
                    // Both sides' reviews appear together.
                    ->when($table === 'market_reviews', fn ($q) => $q->where('shown_at', '<=', now()))
                    ->orderBy('id'));
            }

            foreach (self::LINKS as $table => [$key, $parent]) {
                $ids = DB::table($parent)->where('company_id', $company->id)->select('id');
                $this->addRows($zip, $work, $table, DB::table($table)->whereIn($key, $ids)->orderBy($key));
            }

            $this->addFiles($zip, $work, $company);
            $this->addErpFiles($zip, $work, $company, 'erp_expenses', 'receipt', 'receipts');
            $this->addErpFiles($zip, $work, $company, 'erp_contracts', 'file', 'contracts');
            $this->addErpFiles($zip, $work, $company, 'job_applications', 'cv', 'cvs');
            $this->addErpFiles($zip, $work, $company, 'market_messages', 'file', 'market-messages');
            $this->addErpFiles($zip, $work, $company, 'market_deliveries', 'file', 'market-deliveries');

            $people = DB::table('users')->whereIn('id', array_keys($this->people))->orderBy('id')->get(['id', 'name', 'email']);
            $zip->addFromString('people.json', $this->json($people->all()));

            // Writes the archive; the files added by path must exist until now.
            if (! $zip->close()) {
                throw new RuntimeException('Could not write the export archive.');
            }

            $target = 'exports/'.$company->id.'/'.Str::uuid().'.zip';
            $stream = fopen($zipPath, 'rb');

            if ($stream === false || ! $this->storage->disk()->writeStream($target, $stream)) {
                throw new RuntimeException('Could not store the export archive.');
            }

            if (is_resource($stream)) {
                fclose($stream);
            }

            return $target;
        } finally {
            Disk::deleteDirectory($work);
            Disk::delete($zipPath);
        }
    }

    /**
     * Writes one table as a JSON array, a row at a time.
     */
    private function addRows(ZipArchive $zip, string $work, string $table, Builder $query): void
    {
        $path = $work.'/'.$table.'.json';
        $out = fopen($path, 'w');

        if ($out === false) {
            throw new RuntimeException("Could not write {$table}.");
        }

        fwrite($out, '[');
        $first = true;

        foreach ($query->cursor() as $row) {
            $row = array_diff_key((array) $row, array_flip(self::SECRET));

            foreach (self::ENCRYPTED[$table] ?? [] as $column) {
                $row[$column] = isset($row[$column]) ? Crypt::decryptString((string) $row[$column]) : null;
            }

            foreach (self::PEOPLE as $column) {
                if (isset($row[$column]) && is_numeric($row[$column])) {
                    $this->people[(int) $row[$column]] = true;
                }
            }

            fwrite($out, ($first ? "\n" : ",\n").$this->json($row, pretty: false));
            $first = false;
        }

        fwrite($out, "\n]\n");
        fclose($out);
        $zip->addFile($path, 'data/'.$table.'.json');
    }

    /**
     * Each file's current version, in its folders, with a list of them.
     */
    private function addFiles(ZipArchive $zip, string $work, Company $company): void
    {
        $this->folders = DB::table('folders')->where('company_id', $company->id)->whereNull('deleted_at')
            ->get(['id', 'parent_id', 'kind', 'name', 'department_id', 'project_id', 'restricted'])
            ->keyBy('id')
            ->all();
        $this->departments = DB::table('departments')->where('company_id', $company->id)->pluck('name', 'id')->all();
        $this->projects = DB::table('projects')->where('company_id', $company->id)->pluck('name', 'id')->all();
        $this->companyName = $company->name;
        $this->folderPaths = [];

        $versions = DB::table('file_versions')->where('company_id', $company->id)->get(['id', 'disk', 'path'])->keyBy('id');
        $taken = [];
        $listed = [];
        $files = DB::table('files')->where('company_id', $company->id)->whereNull('deleted_at')
            ->where('restricted', false)->orderBy('id')->cursor();

        foreach ($files as $file) {
            $folderPath = $this->folderPath((int) $file->folder_id);
            $version = $versions->get($file->current_version_id);

            if ($folderPath === null || ! $version) {
                continue;
            }

            $name = $this->unique($folderPath.'/'.$this->segment((string) $file->name), $taken);

            if (! $this->addBlob($zip, $work.'/blob-'.$file->id, (string) $version->disk, (string) $version->path, 'files/'.$name)) {
                continue;
            }

            if ($file->uploaded_by) {
                $this->people[(int) $file->uploaded_by] = true;
            }

            $listed[] = [
                'path' => 'files/'.$name,
                'id' => $file->id,
                'size' => (int) $file->size,
                'mime_type' => $file->mime_type,
                'uploaded_by' => $file->uploaded_by,
                'updated_at' => $file->updated_at,
            ];
        }

        $zip->addFromString('files.json', $this->json($listed));
    }

    /**
     * Receipts of expenses, signed contracts and CVs, each named by its row's id
     * in data/<table>.json.
     */
    private function addErpFiles(ZipArchive $zip, string $work, Company $company, string $table, string $prefix, string $folder): void
    {
        $rows = DB::table($table)->where('company_id', $company->id)->whereNotNull($prefix.'_path')
            ->orderBy('id')->select(['id', $prefix.'_disk as disk', $prefix.'_path as path', $prefix.'_name as name'])->cursor();

        foreach ($rows as $row) {
            $this->addBlob($zip, $work.'/'.$folder.'-'.$row->id, (string) $row->disk, (string) $row->path, $folder.'/'.$row->id.'-'.$this->segment((string) $row->name));
        }
    }

    /**
     * Copies one stored file into the ZIP; false when it's gone from disk.
     */
    private function addBlob(ZipArchive $zip, string $copy, string $disk, string $path, string $name): bool
    {
        $in = $this->storage->open($disk, $path);

        if (! is_resource($in)) {
            return false;
        }

        $out = fopen($copy, 'w');

        if ($out === false) {
            throw new RuntimeException('Could not copy a file for the export.');
        }

        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        $zip->addFile($copy, $name);

        return true;
    }

    /**
     * A folder's path in the ZIP, or null when it, or a folder above it,
     * is left out (My files, restricted).
     */
    private function folderPath(int $id): ?string
    {
        if (array_key_exists($id, $this->folderPaths)) {
            return $this->folderPaths[$id];
        }

        // Settles the folder first, so a broken loop of parents ends here.
        $this->folderPaths[$id] = null;
        $folder = $this->folders[$id] ?? null;

        if (! $folder || $folder->restricted || $folder->kind === FolderKind::Personal->value) {
            return null;
        }

        $name = match ($folder->kind) {
            FolderKind::Company->value => $this->companyName,
            FolderKind::Department->value => $this->departments[(int) $folder->department_id] ?? $folder->name,
            FolderKind::Project->value => $this->projects[(int) $folder->project_id] ?? $folder->name,
            default => $folder->name,
        };

        $parent = $folder->parent_id ? $this->folderPath((int) $folder->parent_id) : '';

        return $this->folderPaths[$id] = $parent === null ? null : ltrim($parent.'/'.$this->segment((string) $name), '/');
    }

    /**
     * The path, or the path with " (2)", " (3)" before its extension when
     * another file took it.
     *
     * @param  array<string, true>  $taken
     */
    private function unique(string $path, array &$taken): string
    {
        $dot = strrpos($path, '.');
        $slash = strrpos($path, '/');
        [$base, $extension] = $dot !== false && $dot > (int) $slash
            ? [substr($path, 0, $dot), substr($path, $dot)]
            : [$path, ''];
        $candidate = $path;

        for ($i = 2; isset($taken[mb_strtolower($candidate)]); $i++) {
            $candidate = $base.' ('.$i.')'.$extension;
        }

        $taken[mb_strtolower($candidate)] = true;

        return $candidate;
    }

    /**
     * A name that's safe as one part of a path inside the ZIP.
     */
    private function segment(string $name): string
    {
        $name = trim((string) preg_replace('/[\/\\\\:*?"<>|\x00-\x1F]+/u', '_', $name), ' .');

        return $name === '' ? '_' : $name;
    }

    private function readme(Company $company): string
    {
        return implode("\n", [
            "{$company->name}: data exported from Taskora on ".now()->toDateTimeString().' UTC.',
            '',
            'company.json  The company profile.',
            'people.json   Everyone the data mentions, by id.',
            'data/         One JSON file per table, as stored.',
            'files/        The latest version of each file, in its folders.',
            'files.json    The list of those files.',
            '',
            'Not included: chat messages, everyone\'s "My files", and restricted folders and files.',
            '',
        ]);
    }

    private function json(mixed $value, bool $pretty = true): string
    {
        return $pretty
            ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)
            : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
