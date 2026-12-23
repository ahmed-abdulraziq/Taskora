<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Bulk invite (T-120): a CSV of email, name, department and role. The
 * file is checked first and every row shown, with the reason a row can't
 * be sent; then the good rows are invited, each checked again.
 */
class ImportInvitations
{
    public const MAX_ROWS = 500;

    /** Column names the first line may use, in English or Arabic. */
    private const HEADERS = [
        'email' => ['email', 'e-mail', 'mail', 'البريد', 'البريد الإلكتروني', 'الإيميل'],
        'name' => ['name', 'full name', 'الاسم'],
        'department' => ['department', 'القسم'],
        'role' => ['role', 'الدور'],
    ];

    public function __construct(private InviteMember $invite, private UsageLimits $limits) {}

    /**
     * The file's rows.
     *
     * @return list<array{email: string, name: string, department: string, role: string}>
     */
    public function read(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');

        if ($handle === false) {
            return [];
        }

        $rows = [];
        $columns = ['email' => 0, 'name' => 1, 'department' => 2, 'role' => 3];
        $first = true;

        while (($line = fgetcsv($handle, 4096, $this->delimiter($file), '"', '')) !== false) {
            $cells = array_map(fn ($cell) => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell)), $line);

            if ($first) {
                $first = false;

                if (($header = $this->header($cells)) !== null) {
                    $columns = $header;

                    continue;
                }
            }

            if (implode('', $cells) === '') {
                continue;
            }

            $rows[] = [
                'email' => $cells[$columns['email']] ?? '',
                'name' => $cells[$columns['name'] ?? -1] ?? '',
                'department' => $cells[$columns['department'] ?? -1] ?? '',
                'role' => $cells[$columns['role'] ?? -1] ?? '',
            ];

            if (count($rows) > self::MAX_ROWS) {
                break;
            }
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Each row with what it would send, or why it can't be sent.
     *
     * @param  list<array{email?: mixed, name?: mixed, department?: mixed, role?: mixed}>  $rows
     * @return list<array{line: int, email: string, name: string, department: string, department_id: int|null, role: string, error: string|null}>
     */
    public function check(Company $company, Membership $inviter, array $rows): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('companies.import.too_many', ['max' => self::MAX_ROWS])]);
        }

        $departments = Department::withoutGlobalScopes()->where('company_id', $company->id)->get(['id', 'name'])
            ->mapWithKeys(fn (Department $d) => [mb_strtolower($d->name) => $d->id]);
        $members = $company->memberships()->where('status', MemberStatus::Active)
            ->join('users', 'users.id', '=', 'company_user.user_id')
            ->pluck('users.email')
            ->map(fn ($email) => mb_strtolower((string) $email))
            ->flip();
        $pending = Invitation::withoutGlobalScopes()->where('company_id', $company->id)->pending()->pluck('email')
            ->map(fn ($email) => mb_strtolower((string) $email))
            ->flip();
        $limits = $this->limits->limitsFor($company);
        $free = max(0, $limits['max_members'] - $this->limits->seatsUsed($company));

        $seen = [];
        $out = [];

        foreach (array_values($rows) as $i => $row) {
            $email = mb_strtolower(trim(is_string($row['email'] ?? null) ? $row['email'] : ''));
            $name = mb_substr(trim(is_string($row['name'] ?? null) ? $row['name'] : ''), 0, 120);
            $departmentName = trim(is_string($row['department'] ?? null) ? $row['department'] : '');
            $roleName = trim(is_string($row['role'] ?? null) ? $row['role'] : '');
            $role = $this->role($roleName);
            $departmentId = $departmentName === '' ? null : ($departments[mb_strtolower($departmentName)] ?? null);

            $error = match (true) {
                filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'email',
                isset($seen[$email]) => 'duplicate',
                isset($members[$email]) => 'member',
                $role === null => 'role',
                ! $inviter->role->canAssign($role) => 'role_not_allowed',
                $departmentName !== '' && $departmentId === null => 'department',
                // A renewed invitation keeps its seat.
                ! isset($pending[$email]) && $free <= 0 => 'limit',
                default => null,
            };

            if ($error === null && ! isset($pending[$email])) {
                $free--;
            }

            $seen[$email] = true;
            $out[] = [
                'line' => $i + 1,
                'email' => $email,
                'name' => $name,
                'department' => $departmentName,
                'department_id' => $departmentId,
                'role' => $role->value ?? $roleName,
                'error' => $error === null ? null : (string) __('companies.import.errors.'.$error, ['limit' => $limits['max_members']]),
            ];
        }

        return $out;
    }

    /**
     * Invites the rows that pass the check again.
     *
     * @param  list<array{email?: mixed, name?: mixed, department?: mixed, role?: mixed}>  $rows
     * @return array{sent: int, skipped: int}
     */
    public function send(Company $company, Membership $inviter, array $rows): array
    {
        $sent = 0;
        $checked = $this->check($company, $inviter, $rows);

        foreach ($checked as $row) {
            if ($row['error'] !== null) {
                continue;
            }

            app(CurrentCompany::class)->runAs($company, fn () => $this->invite->handle($company, $inviter, [
                'email' => $row['email'],
                'name' => $row['name'] !== '' ? $row['name'] : null,
                'role' => CompanyRole::from($row['role']),
                'department_id' => $row['department_id'],
            ]));
            $sent++;
        }

        return ['sent' => $sent, 'skipped' => count($checked) - $sent];
    }

    /**
     * A role as written in the file: its key, or its name in English or
     * Arabic. Empty means Member.
     */
    private function role(string $value): ?CompanyRole
    {
        if ($value === '') {
            return CompanyRole::Member;
        }

        $value = mb_strtolower($value);

        foreach (CompanyRole::cases() as $role) {
            $names = [$role->value, mb_strtolower((string) trans('companies.roles.'.$role->value, [], 'en')), (string) trans('companies.roles.'.$role->value, [], 'ar')];

            if (in_array($value, $names, true)) {
                return $role;
            }
        }

        return null;
    }

    /**
     * The columns, when the first line names them.
     *
     * @param  list<string>  $cells
     * @return array<string, int>|null
     */
    private function header(array $cells): ?array
    {
        $columns = [];

        foreach ($cells as $i => $cell) {
            foreach (self::HEADERS as $column => $names) {
                if (in_array(mb_strtolower($cell), $names, true)) {
                    $columns[$column] ??= $i;
                }
            }
        }

        return isset($columns['email']) ? $columns : null;
    }

    /**
     * Excel in Arabic or European settings saves with semicolons.
     */
    private function delimiter(UploadedFile $file): string
    {
        $first = strtok((string) file_get_contents($file->getRealPath(), false, null, 0, 4096), "\n") ?: '';

        return substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    }
}
