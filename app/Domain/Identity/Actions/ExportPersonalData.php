<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Files\Support\FileStorage;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File as Disk;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;
use ZipArchive;

/**
 * Packs what Taskora holds about one person into a ZIP (T-603): their
 * profile and sign-in methods, the companies they're in, and what they did
 * there (time, timesheets, leave, attendance, days from home, advances, contracts, payslips, tasks, comments, meetings, messages, uploads),
 * each as JSON and as CSV.
 *
 * The files themselves belong to their companies and come with the
 * company's export. Secrets (password, 2FA, tokens) never leave.
 */
class ExportPersonalData
{
    /** Whose data this is. */
    private int $userId = 0;

    /** @var array<int, int> the tasks assigned to them, by id */
    private array $assigned = [];

    public function __construct(private FileStorage $storage) {}

    /**
     * @return string where the ZIP is on the files disk
     */
    public function handle(User $user): string
    {
        $this->userId = $user->id;
        $this->assigned = DB::table('task_user')->where('user_id', $user->id)->pluck('task_id')->map(fn ($id) => (int) $id)->flip()->all();
        $zipPath = storage_path('app/private/personal-export-'.Str::uuid().'.zip');
        Disk::ensureDirectoryExists(dirname($zipPath));
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not start the export archive.');
        }

        try {
            $zip->addFromString('README.txt', $this->readme($user));
            $zip->addFromString('profile.json', $this->json($this->profile($user)));

            foreach ($this->datasets($user) as $name => $query) {
                $rows = array_values($query->get()->map(fn (stdClass $row) => $this->row((array) $row))->all());
                $zip->addFromString($name.'.json', $this->json($rows));
                $zip->addFromString($name.'.csv', $this->csv($rows));
            }

            if (! $zip->close()) {
                throw new RuntimeException('Could not write the export archive.');
            }

            $target = 'exports/users/'.$user->id.'/'.Str::uuid().'.zip';
            $stream = fopen($zipPath, 'rb');

            if ($stream === false || ! $this->storage->disk()->writeStream($target, $stream)) {
                throw new RuntimeException('Could not store the export archive.');
            }

            if (is_resource($stream)) {
                fclose($stream);
            }

            return $target;
        } finally {
            Disk::delete($zipPath);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'language' => $user->locale,
            'created_at' => $user->created_at?->toIso8601String(),
            'terms_accepted_at' => $user->terms_accepted_at?->toIso8601String(),
            'terms_version' => $user->terms_version,
            'two_factor' => $user->two_factor_confirmed_at !== null,
            'notification_preferences' => $user->notification_preferences,
            'sign_in_with' => DB::table('social_accounts')->where('user_id', $user->id)->orderBy('id')
                ->get(['provider', 'email', 'last_used_at', 'created_at'])->all(),
            'passkeys' => DB::table('passkeys')->where('user_id', $user->id)->orderBy('id')
                ->get(['name', 'last_used_at', 'created_at'])->all(),
            'devices' => DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)->orderBy('id')
                ->get(['name', 'last_used_at', 'expires_at', 'created_at'])->all(),
        ];
    }

    /**
     * One query per file, named by the file.
     *
     * @return array<string, Builder>
     */
    private function datasets(User $user): array
    {
        $taskRef = fn (Builder $q) => $q->leftJoin('tasks', 'tasks.id', '=', 'x.task_id')
            ->leftJoin('projects', 'projects.id', '=', 'tasks.project_id');

        return [
            'companies' => DB::table('company_user as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->leftJoin('departments', 'departments.id', '=', 'x.department_id')
                ->leftJoin('company_roles', 'company_roles.id', '=', 'x.custom_role_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select(['companies.name as company', 'x.role', 'company_roles.name as custom_role', 'x.status', 'x.job_title', 'departments.name as department', 'x.joined_at']),

            'time_entries' => $taskRef(DB::table('time_entries as x'))
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.spent_on')->orderBy('x.id')
                ->select([
                    'companies.name as company', 'projects.name as project', 'projects.key as task_key', 'tasks.number as task_number', 'tasks.title as task_title',
                    'x.spent_on as date', DB::raw('round(x.duration_seconds / 60.0) as minutes'), 'x.billable', 'x.source', 'x.note', 'x.started_at', 'x.ended_at',
                ]),

            'timesheets' => DB::table('timesheets as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.week_start')
                ->select(['companies.name as company', 'x.week_start', 'x.status', DB::raw('round(x.total_seconds / 3600.0, 2) as hours'), 'x.submitted_at', 'x.reviewed_at', 'x.review_note']),

            'leave' => DB::table('erp_leave_requests as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->join('erp_leave_types', 'erp_leave_types.id', '=', 'x.leave_type_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.starts_on')->orderBy('x.id')
                ->select([
                    'companies.name as company', 'erp_leave_types.name as type', 'x.starts_on', 'x.ends_on', 'x.part', DB::raw('x.halves / 2.0 as days'),
                    'x.reason', 'x.status', 'x.reviewed_at', 'x.review_note', 'x.created_at',
                ]),

            'performance_reviews' => DB::table('performance_reviews as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)->whereNotNull('x.shared_at')
                ->orderBy('x.id')
                ->select(['companies.name as company', 'x.reviewer_name', 'x.from_month', 'x.to_month', 'x.level', 'x.strengths', 'x.improve', 'x.goals', 'x.numbers', 'x.shared_at', 'x.reply', 'x.acknowledged_at']),

            'assets' => DB::table('asset_custodies as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->join('company_assets', 'company_assets.id', '=', 'x.company_asset_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select(['companies.name as company', 'company_assets.name', 'company_assets.serial', 'x.given_on', 'x.due_on', 'x.given_note', 'x.confirmed_at', 'x.returned_on', 'x.returned_note']),

            'requests' => DB::table('staff_requests as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select(['companies.name as company', 'x.name', 'x.answers', 'x.note', 'x.status', 'x.closed_at', 'x.created_at']),

            'attendance' => DB::table('erp_attendance as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.in_at')
                ->select(['companies.name as company', 'x.day', 'x.in_at', 'x.out_at', 'x.came_from', 'x.note']),

            'home_requests' => DB::table('erp_home_requests as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.starts_on')->orderBy('x.id')
                ->select(['companies.name as company', 'x.starts_on', 'x.ends_on', 'x.weekdays', 'x.reason', 'x.status', 'x.reviewed_at', 'x.review_note', 'x.created_at']),

            'advances' => DB::table('erp_advances as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select([
                    'companies.name as company', 'x.amount', 'x.currency', 'x.installments', 'x.first_due_on', 'x.reason', 'x.status',
                    'x.reviewed_at', 'x.review_note', 'x.paid_on', 'x.repaid_total', 'x.created_at',
                ]),

            'contracts' => DB::table('erp_contracts as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.starts_on')->orderBy('x.id')
                ->select([
                    'companies.name as company', 'x.kind', 'x.job_title', 'x.starts_on', 'x.ends_on', 'x.probation_ends_on',
                    'x.basic', 'x.housing', 'x.transport', 'x.other', 'x.currency',
                ]),

            // Once approved, as in the app.
            'payslips' => DB::table('erp_payslips as x')
                ->join('erp_payrolls', 'erp_payrolls.id', '=', 'x.payroll_id')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)->where('erp_payrolls.status', '!=', 'draft')
                ->orderBy('erp_payrolls.month')->orderBy('x.id')
                ->select(['companies.name as company', 'erp_payrolls.month', 'x.gross', 'x.deductions', 'x.net', 'erp_payrolls.currency', 'erp_payrolls.paid_on']),

            'settlements' => DB::table('erp_settlements as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)->where('x.status', '!=', 'draft')
                ->orderBy('x.left_on')->orderBy('x.id')
                ->select(['companies.name as company', 'x.service_from', 'x.left_on', 'x.wage', 'x.award', 'x.leave_days', 'x.leave_pay', 'x.advances', 'x.total', 'x.currency', 'x.paid_on']),

            'tasks' => DB::table('tasks')
                ->join('companies', 'companies.id', '=', 'tasks.company_id')
                ->join('projects', 'projects.id', '=', 'tasks.project_id')
                ->leftJoin('task_statuses', 'task_statuses.id', '=', 'tasks.status_id')
                ->where(fn (Builder $q) => $q->where('tasks.created_by', $user->id)
                    ->orWhereIn('tasks.id', DB::table('task_user')->where('user_id', $user->id)->select('task_id')))
                ->orderBy('tasks.id')
                ->select([
                    'companies.name as company', 'projects.name as project', 'projects.key as task_key', 'tasks.number as task_number', 'tasks.title',
                    'task_statuses.name as status', 'tasks.priority', 'tasks.due_on', 'tasks.completed_at', 'tasks.created_at',
                    'tasks.created_by as created_by_me', 'tasks.id as assigned_to_me',
                ]),

            'comments' => $taskRef(DB::table('comments as x'))
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select(['companies.name as company', 'projects.key as task_key', 'tasks.number as task_number', 'x.body', 'x.created_at', 'x.edited_at']),

            'meetings' => DB::table('meetings')
                ->join('companies', 'companies.id', '=', 'meetings.company_id')
                ->leftJoin('meeting_attendees as a', fn ($join) => $join->on('a.meeting_id', '=', 'meetings.id')->where('a.user_id', $user->id))
                ->where(fn (Builder $q) => $q->where('meetings.organizer_id', $user->id)->orWhereNotNull('a.id'))
                ->orderBy('meetings.starts_at')
                ->select([
                    'companies.name as company', 'meetings.title', 'meetings.starts_at', 'meetings.ends_at', 'meetings.status',
                    'meetings.organizer_id as organizer', 'a.response', 'a.attended',
                ]),

            'messages' => DB::table('messages as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->join('conversations', 'conversations.id', '=', 'x.conversation_id')
                ->where('x.user_id', $user->id)
                ->whereNull('x.deleted_at')
                ->orderBy('x.id')
                ->select(['companies.name as company', 'conversations.type as conversation_type', 'conversations.name as conversation', 'x.body', 'x.created_at', 'x.edited_at']),

            'uploads' => DB::table('files as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.uploaded_by', $user->id)
                ->whereNull('x.deleted_at')
                ->orderBy('x.id')
                ->select(['companies.name as company', 'x.name', 'x.size', 'x.mime_type', 'x.created_at']),

            'freelancer_page' => DB::table('freelancer_profiles as x')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select(['x.slug', 'x.headline', 'x.specialty', 'x.skills', 'x.bio', 'x.city', 'x.works', 'x.published', 'x.verify_status', 'x.created_at']),

            'freelance_offers' => DB::table('market_offers as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->join('market_projects', 'market_projects.id', '=', 'x.market_project_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select(['companies.name as company', 'market_projects.title as project', 'x.amount', 'market_projects.currency', 'x.days', 'x.message', 'x.status', 'x.created_at']),

            'freelance_agreements' => DB::table('market_agreements as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->join('market_projects', 'market_projects.id', '=', 'x.market_project_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select([
                    'companies.name as company', 'market_projects.title as project', 'x.amount', 'x.currency', 'x.deliverables', 'x.due_on', 'x.status',
                    'x.started_at', 'x.completed_at', 'x.cancelled_at', 'x.paid_at', 'x.received_at',
                ]),

            'freelance_messages' => DB::table('market_messages as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->join('market_offers', 'market_offers.id', '=', 'x.market_offer_id')
                ->join('market_projects', 'market_projects.id', '=', 'market_offers.market_project_id')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select(['companies.name as company', 'market_projects.title as project', 'x.body', 'x.file_name', 'x.created_at']),

            'freelance_reviews' => DB::table('market_reviews as x')
                ->join('companies', 'companies.id', '=', 'x.company_id')
                ->where('x.author_id', $user->id)
                ->orderBy('x.id')
                ->select(['companies.name as company', 'x.side', 'x.rating', 'x.body', 'x.created_at']),

            'account_history' => DB::table('security_events as x')
                ->where('x.user_id', $user->id)
                ->orderBy('x.id')
                ->select(['x.event', 'x.ip', 'x.user_agent', 'x.created_at']),
        ];
    }

    /**
     * Joins a task's project key and number into its reference (WEB-12),
     * and turns the person's ids into yes or no (1 or 0).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function row(array $row): array
    {
        $out = [];

        foreach ($row as $column => $value) {
            $out += match ($column) {
                'task_key' => ['task' => $value !== null && $row['task_number'] !== null ? $value.'-'.$row['task_number'] : null],
                'task_number' => [],
                'created_by_me', 'organizer' => [$column => (int) $value === $this->userId ? 1 : 0],
                'assigned_to_me' => [$column => isset($this->assigned[(int) $value]) ? 1 : 0],
                default => [$column => $value],
            };
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');

        if ($out === false) {
            throw new RuntimeException('Could not write a CSV file.');
        }

        // The mark lets Excel read Arabic as UTF-8.
        fwrite($out, "\u{FEFF}");

        if ($rows !== []) {
            fputcsv($out, array_keys($rows[0]), escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(fn (mixed $value) => is_scalar($value) || $value === null ? $value : json_encode($value), $row), escape: '');
            }
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    private function readme(User $user): string
    {
        return implode("\n", [
            "{$user->name}: personal data exported from Taskora on ".now()->toDateTimeString().' UTC.',
            '',
            'profile.json          Your profile, sign-in methods, passkeys and signed-in devices.',
            'companies             The companies you are in, with your role there.',
            'time_entries          Every time entry you logged.',
            'timesheets            Your weekly timesheets and their reviews.',
            'leave                 Leave you asked for.',
            'attendance            When you came in and left.',
            'home_requests         Days you asked to work from home.',
            'advances              Salary advances and what you paid back.',
            'contracts             Your contracts and what they pay.',
            'payslips              Your approved payslips.',
            'tasks                 Tasks assigned to you or created by you.',
            'comments              Comments you wrote on tasks.',
            'meetings              Meetings you organized or were invited to.',
            'messages              Chat messages you sent.',
            'uploads               Files you uploaded (their names; the files belong to the company).',
            'freelancer_page       Your page on the freelancer marketplace.',
            'freelance_*           Your offers, agreements, messages and reviews there.',
            'account_history       Sign-ins and changes to your account.',
            '',
            'Each list comes as JSON and as CSV (opens in Excel or Google Sheets).',
            '',
        ]);
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    }
}
