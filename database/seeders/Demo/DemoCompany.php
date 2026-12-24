<?php

namespace Database\Seeders\Demo;

use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Enums\RoomVisibility;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\MessageReaction;
use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Clients\Actions\ManageClient;
use App\Domain\Companies\Actions\ManageCustomRoles;
use App\Domain\Companies\Actions\ManageHolidays;
use App\Domain\Companies\Actions\UpdateMember;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Models\Team;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Actions\CreateFolder;
use App\Domain\Files\Actions\SetRestricted;
use App\Domain\Files\Actions\ShareItem;
use App\Domain\Files\Actions\UploadFile;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Projects\Actions\CalculateProjectProgress;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Actions\ManageMilestones;
use App\Domain\Projects\Actions\SetProjectMember;
use App\Domain\Projects\Models\Label;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Domain\Tasks\Enums\StatusCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Faker\Factory as Faker;
use Faker\Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds one company full of believable data, the way people would have
 * made it over a couple of months: departments and teams, employees with
 * managers and custom roles, clients, projects with tasks on their
 * boards, sprints with their burndown, milestones, comments, two months
 * of time entries and timesheets, folders with their permissions,
 * meetings with agendas and action items, chat, notifications, the audit
 * log (T-415), and the ERP's quotes, statements and expenses.
 *
 * The structure goes through the app's own Actions, so it gets what real
 * data gets (default statuses, leads, folders, chat rooms). The bulk rows
 * (tasks, time, messages) are inserted in batches to keep 300 companies
 * quick to seed.
 */
class DemoCompany
{
    /** People, projects and so on for each size. */
    public const SIZES = [
        'small' => ['people' => 6, 'departments' => 2, 'teams' => 1, 'projects' => 2, 'tasks' => 18, 'meetings' => 5, 'messages' => 40, 'files' => 3],
        'medium' => ['people' => 18, 'departments' => 4, 'teams' => 3, 'projects' => 6, 'tasks' => 35, 'meetings' => 12, 'messages' => 120, 'files' => 6],
        'large' => ['people' => 40, 'departments' => 7, 'teams' => 5, 'projects' => 12, 'tasks' => 60, 'meetings' => 25, 'messages' => 300, 'files' => 10],
    ];

    /** Weeks of time entries and timesheets behind today. */
    private const WEEKS = 8;

    private const COLORS = ['blue', 'green', 'purple', 'orange', 'teal', 'pink', 'indigo', 'red', 'amber'];

    private const ICONS = ['folder', 'rocket', 'code', 'megaphone', 'palette', 'briefcase'];

    private Generator $faker;

    private Company $company;

    private int $index = 0;

    private string $locale = 'ar';

    private User $owner;

    /** @var array<int, User> */
    private array $people = [];

    /** @var array<int, CompanyRole> by user id */
    private array $roles = [];

    /** @var array<int, Project> */
    private array $projects = [];

    /** @var array<string, User> sign-in accounts to place, by role */
    private array $accounts = [];

    /** @var array<int, int> ids of the placed accounts that aren't Guests */
    private array $featured = [];

    /** @var array<int, bool> project id => billable */
    private array $billable = [];

    /** @var array<int, array<int, int>> project id => member ids */
    private array $projectMembers = [];

    public function __construct(
        private CurrentCompany $current,
        private CreateProject $createProject,
        private SetProjectMember $setMember,
        private CalculateProjectProgress $progress,
        private UploadFile $upload,
        private FolderRoots $roots,
        private ChatRooms $chatRooms,
        private ManageClient $manageClients,
        private ManageMilestones $manageMilestones,
        private ManageCustomRoles $manageRoles,
        private UpdateMember $updateMember,
        private CreateFolder $createFolder,
        private SetRestricted $restrict,
        private ShareItem $share,
        private ManageHolidays $manageHolidays,
        private DemoErp $erp,
    ) {}

    /**
     * @param  'small'|'medium'|'large'  $size
     * @param  array{name?: string, slug?: string, owner?: User, people?: array<string, User>}  $options  people: sign-in accounts that take the first place of their role (by role value)
     */
    public function build(int $index, string $size, string $locale, array $options = []): Company
    {
        $this->reset($index, $locale);
        $plan = self::SIZES[$size];
        $words = Words::for($locale);

        $this->owner = $options['owner'] ?? $this->person(0);
        $this->accounts = $options['people'] ?? [];
        $name = $options['name'] ?? $this->faker->company();

        $this->company = Company::query()->forceCreate([
            'name' => $name,
            'slug' => $options['slug'] ?? Str::limit(Str::slug(Str::ascii($name)) ?: 'company', 30, '').'-'.$index,
            'industry' => $this->faker->randomElement(['software', 'marketing', 'consulting', 'education', 'retail']),
            'size' => $size,
            'country' => $this->faker->randomElement(['EG', 'SA', 'AE', 'JO']),
            'timezone' => 'Africa/Cairo',
            'locale' => $locale,
            'work_week' => [7, 1, 2, 3, 4],
            'created_by' => $this->owner->id,
        ]);

        $this->current->runAs($this->company, fn () => DB::transaction(function () use ($plan, $words) {
            $this->staff($plan, $words);
            $this->customRoles($words);
            $this->buildProjects($plan, $words);
            $this->clients($words);
            $this->sprints($words);
            $this->milestones($words);
            $this->time($words);
            $this->comments($words);
            $this->files($plan, $words);
            $this->meetings($plan, $words);
            $this->chat($plan, $words);
            $this->history($words);
            $this->erp->build($this->company, $this->owner, $this->people, $this->roles);
        }));

        return $this->company;
    }

    private function reset(int $index, string $locale): void
    {
        $this->index = $index;
        $this->locale = $locale;
        $this->faker = Faker::create($locale === 'ar' ? 'ar_EG' : 'en_US');
        $this->faker->seed($index);
        mt_srand($index);
        $this->people = [];
        $this->roles = [];
        $this->projects = [];
        $this->projectMembers = [];
        $this->billable = [];
        $this->accounts = [];
        $this->featured = [];
    }

    private function person(int $n): User
    {
        return User::query()->forceCreate([
            'name' => $this->faker->name(),
            'email' => "user{$n}@company{$this->index}.test",
            'email_verified_at' => now(),
            'password' => Passwords::hash(),
            'locale' => $this->locale,
        ]);
    }

    /**
     * Employees with roles, departments with heads, managers and teams.
     *
     * @param  array<string, int>  $plan
     */
    private function staff(array $plan, Words $words): void
    {
        $count = $plan['people'];

        $this->join($this->owner, CompanyRole::Owner, $words->jobTitle(0));

        for ($n = 1; $n < $count; $n++) {
            $role = match (true) {
                $n === 1 => CompanyRole::Admin,
                $n <= max(2, intdiv($count, 6)) => CompanyRole::Manager,
                $n >= $count - max(1, intdiv($count, 12)) => CompanyRole::Guest,
                default => CompanyRole::Member,
            };

            $account = $this->accounts[$role->value] ?? null;
            unset($this->accounts[$role->value]);

            if ($account && $role !== CompanyRole::Guest) {
                $this->featured[] = $account->id;
            }

            $this->join($account ?? $this->person($n), $role, $words->jobTitle($n));
        }

        $managers = array_values(array_filter($this->people, fn (User $u) => in_array($this->roles[$u->id], [CompanyRole::Owner, CompanyRole::Admin, CompanyRole::Manager], true)));
        $staff = array_values(array_filter($this->people, fn (User $u) => $this->roles[$u->id] !== CompanyRole::Guest));
        $departments = [];

        foreach (array_slice($words->departments(), 0, $plan['departments']) as $i => $name) {
            $departments[] = Department::query()->create([
                'company_id' => $this->company->id,
                'name' => $name,
                'head_user_id' => $managers[$i % count($managers)]->id,
            ]);
        }

        foreach ($staff as $i => $user) {
            $department = $departments[$i % count($departments)];
            DB::table('company_user')
                ->where('company_id', $this->company->id)
                ->where('user_id', $user->id)
                ->update([
                    'department_id' => $department->id,
                    'manager_id' => $department->head_user_id !== $user->id ? $department->head_user_id : $this->owner->id,
                ]);
        }

        foreach (array_slice($words->teams(), 0, $plan['teams']) as $i => $name) {
            $team = Team::query()->create([
                'company_id' => $this->company->id,
                'name' => $name,
                'color' => self::COLORS[$i % count(self::COLORS)],
                'lead_user_id' => $managers[$i % count($managers)]->id,
            ]);

            $members = $this->pick($staff, min(count($staff), mt_rand(3, 8)));
            DB::table('team_user')->insert(array_map(fn (User $u) => [
                'team_id' => $team->id,
                'user_id' => $u->id,
                'created_at' => now(),
                'updated_at' => now(),
            ], $members));
        }
    }

    private function join(User $user, CompanyRole $role, string $jobTitle): void
    {
        $this->company->memberships()->create([
            'user_id' => $user->id,
            'role' => $role,
            'status' => MemberStatus::Active,
            'job_title' => $jobTitle,
            'joined_at' => now()->subDays(mt_rand(30, 400)),
        ]);

        $user->forceFill(['current_company_id' => $this->company->id])->save();
        $this->people[] = $user;
        $this->roles[$user->id] = $role;
    }

    /**
     * Projects with their people, labels and tasks spread over the board.
     *
     * @param  array<string, int>  $plan
     */
    private function buildProjects(array $plan, Words $words): void
    {
        $leads = array_values(array_filter($this->people, fn (User $u) => in_array($this->roles[$u->id], [CompanyRole::Owner, CompanyRole::Admin, CompanyRole::Manager], true)));
        $staff = array_values(array_filter($this->people, fn (User $u) => $this->roles[$u->id] !== CompanyRole::Guest));
        $guests = array_values(array_filter($this->people, fn (User $u) => $this->roles[$u->id] === CompanyRole::Guest));

        foreach (array_slice($words->projects(), 0, $plan['projects']) as $i => $name) {
            $lead = $leads[$i % count($leads)];
            $project = $this->createProject->handle($this->company, $lead, [
                'name' => $name,
                'key' => $words->projectKey($i),
                'description' => $words->sentence($this->faker),
                'icon' => self::ICONS[$i % count(self::ICONS)],
                'color' => self::COLORS[$i % count(self::COLORS)],
                'starts_on' => now()->subWeeks(mt_rand(4, 20))->toDateString(),
                'due_on' => mt_rand(0, 3) > 0 ? now()->addWeeks(mt_rand(2, 26))->toDateString() : null,
            ]);

            $members = [$lead->id];

            foreach ($this->pick($staff, min(count($staff), mt_rand(3, 10))) as $user) {
                if ($user->id !== $lead->id) {
                    $this->setMember->handle($project, $user->id, mt_rand(0, 9) === 0 ? ProjectRole::Viewer : ProjectRole::Member);
                    $members[] = $user->id;
                }
            }

            // The sign-in accounts work on the first two projects.
            foreach ($this->featured as $userId) {
                if ($i < 2 && ! in_array($userId, $members, true)) {
                    $this->setMember->handle($project, $userId, ProjectRole::Member);
                    $members[] = $userId;
                }
            }

            if ($guests !== [] && $i % 3 === 0) {
                $this->setMember->handle($project, $guests[0]->id, ProjectRole::Viewer);
            }

            // A finished project now and then, for the archive.
            if ($i > 0 && $i % 7 === 0) {
                $project->forceFill(['archived_at' => now()->subWeeks(2)])->save();
            }

            $this->projects[] = $project;
            $this->projectMembers[$project->id] = $members;
            $this->tasks($project, $members, $plan['tasks'], $words);
        }

        // Each project belongs to one of the teams.
        $teams = Team::query()->orderBy('id')->pluck('id')->all();

        if ($teams !== []) {
            DB::table('project_team')->insert(array_map(fn (Project $project, int $i) => [
                'project_id' => $project->id,
                'team_id' => $teams[$i % count($teams)],
                'created_at' => now(),
                'updated_at' => now(),
            ], $this->projects, array_keys($this->projects)));
        }
    }

    /**
     * @param  array<int, int>  $members
     */
    private function tasks(Project $project, array $members, int $count, Words $words): void
    {
        $statuses = TaskStatus::query()->where('project_id', $project->id)->orderBy('position')->get();
        $labels = collect($words->labels())->take(4)->values()->map(fn (string $name, int $i) => Label::query()->create([
            'company_id' => $this->company->id,
            'project_id' => $project->id,
            'name' => $name,
            'color' => self::COLORS[($i + 3) % count(self::COLORS)],
        ]));

        $count = (int) round($count * (mt_rand(70, 130) / 100));
        $rows = [];

        for ($n = 1; $n <= $count; $n++) {
            // Older tasks are more likely done.
            $age = $n / $count;
            $category = match (true) {
                $age < 0.45 => StatusCategory::Done,
                $age < 0.6 => StatusCategory::Review,
                $age < 0.8 => StatusCategory::InProgress,
                default => StatusCategory::Todo,
            };
            $status = $statuses->first(fn (TaskStatus $s) => $s->category === $category) ?? $statuses->first();
            $created = now()->subDays((int) round((1 - $age) * 70) + mt_rand(0, 5));
            $due = mt_rand(0, 2) > 0 ? $created->copy()->addDays(mt_rand(3, 40)) : null;

            $rows[] = [
                'company_id' => $this->company->id,
                'project_id' => $project->id,
                'status_id' => $status?->id,
                'number' => $n,
                'title' => $words->task($this->faker),
                'description' => mt_rand(0, 2) === 0 ? $words->sentence($this->faker) : null,
                'type' => $this->faker->randomElement(['feature', 'feature', 'bug', 'chore', 'spike']),
                'priority' => $this->faker->randomElement(['low', 'medium', 'medium', 'high', 'urgent']),
                'story_points' => mt_rand(0, 1) ? $this->faker->randomElement([1, 2, 3, 5, 8]) : null,
                'estimate_minutes' => mt_rand(0, 1) ? mt_rand(1, 16) * 30 : null,
                'starts_on' => $created->toDateString(),
                'due_on' => $due?->toDateString(),
                'completed_at' => $category === StatusCategory::Done ? $created->copy()->addDays(mt_rand(1, 14)) : null,
                'position' => $n,
                'created_by' => $members[array_rand($members)],
                'created_at' => $created,
                'updated_at' => $created,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('tasks')->insert($chunk);
        }

        $project->forceFill(['task_counter' => $count])->save();

        /** @var array<int, int> $taskIds */
        $taskIds = DB::table('tasks')->where('project_id', $project->id)->orderBy('number')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $assignees = [];
        $tagged = [];

        foreach ($taskIds as $i => $taskId) {
            foreach ($this->pick($members, mt_rand(0, 4) === 0 ? 2 : 1) as $userId) {
                $assignees[] = ['task_id' => $taskId, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()];
            }

            if ($labels->isNotEmpty() && mt_rand(0, 2) === 0) {
                $tagged[] = ['label_id' => $labels[$i % $labels->count()]->id, 'task_id' => $taskId];
            }
        }

        foreach (array_chunk($assignees, 500) as $chunk) {
            DB::table('task_user')->insert($chunk);
        }

        DB::table('label_task')->insert($tagged);

        // A few subtasks and dependencies, so those screens have something.
        if (count($taskIds) > 10) {
            foreach (array_slice($taskIds, -6, 3) as $i => $parent) {
                DB::table('tasks')->where('id', $taskIds[$i])->update(['parent_id' => $parent]);
            }

            DB::table('task_dependencies')->insert([
                'task_id' => $taskIds[count($taskIds) - 1],
                'depends_on_id' => $taskIds[count($taskIds) - 2],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->progress->handle($project->id);
    }

    /**
     * Eight weeks of time on the tasks people work on, and their timesheets.
     */
    private function time(Words $words): void
    {
        $rows = [];
        $weeks = [];
        $start = now()->startOfWeek(Carbon::SUNDAY)->subWeeks(self::WEEKS);

        foreach ($this->people as $user) {
            if ($this->roles[$user->id] === CompanyRole::Guest) {
                continue;
            }

            $projects = array_keys(array_filter($this->projectMembers, fn (array $ids) => in_array($user->id, $ids, true)));

            if ($projects === []) {
                continue;
            }

            $tasks = DB::table('task_user')
                ->join('tasks', 'tasks.id', '=', 'task_user.task_id')
                ->where('task_user.user_id', $user->id)
                ->whereIn('tasks.project_id', $projects)
                ->get(['tasks.id', 'tasks.project_id']);

            if ($tasks->isEmpty()) {
                continue;
            }

            // Dates are immutable in this app: every change makes a new one.
            for ($day = $start; $day->lt(now()->startOfDay()); $day = $day->addDay()) {
                if ($day->isFriday() || $day->isSaturday() || mt_rand(0, 9) === 0) {
                    continue;
                }

                $clock = $day->copy()->setTime(9, mt_rand(0, 30));

                for ($k = 0, $n = mt_rand(1, 3); $k < $n; $k++) {
                    $task = $tasks[mt_rand(0, $tasks->count() - 1)];
                    $seconds = mt_rand(2, 10) * 900;
                    $timer = mt_rand(0, 1) === 1;
                    $rows[] = [
                        'company_id' => $this->company->id,
                        'user_id' => $user->id,
                        'project_id' => $task->project_id,
                        'task_id' => $task->id,
                        'spent_on' => $day->toDateString(),
                        'started_at' => $timer ? $clock->copy() : null,
                        'ended_at' => $timer ? $clock->copy()->addSeconds($seconds) : null,
                        'duration_seconds' => $seconds,
                        'source' => $timer ? 'timer' : 'manual',
                        'note' => mt_rand(0, 3) === 0 ? $words->timeNote($this->faker) : null,
                        'billable' => ($this->billable[$task->project_id] ?? false) && mt_rand(0, 5) > 0,
                        'created_at' => $day->copy()->setTime(18, 0),
                        'updated_at' => $day->copy()->setTime(18, 0),
                    ];
                    $clock = $clock->addSeconds($seconds + 600);
                    $week = $day->copy()->startOfWeek(Carbon::SUNDAY)->toDateString();
                    $weeks[$user->id][$week] = ($weeks[$user->id][$week] ?? 0) + $seconds;
                }
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('time_entries')->insert($chunk);
        }

        $sheets = [];
        $current = now()->startOfWeek(Carbon::SUNDAY)->toDateString();

        foreach ($weeks as $userId => $totals) {
            foreach ($totals as $week => $seconds) {
                $status = match (true) {
                    $week === $current => 'draft',
                    $week >= now()->startOfWeek(Carbon::SUNDAY)->subWeek()->toDateString() => mt_rand(0, 1) ? 'submitted' : 'draft',
                    default => mt_rand(0, 9) === 0 ? 'rejected' : 'approved',
                };
                $submitted = Carbon::parse($week)->addDays(5);
                $sheets[] = [
                    'company_id' => $this->company->id,
                    'user_id' => $userId,
                    'week_start' => $week,
                    'status' => $status,
                    'total_seconds' => $seconds,
                    'submitted_at' => $status === 'draft' ? null : $submitted,
                    'reviewed_by' => in_array($status, ['approved', 'rejected'], true) ? $this->owner->id : null,
                    'reviewed_at' => in_array($status, ['approved', 'rejected'], true) ? $submitted->copy()->addDay() : null,
                    'created_at' => $submitted,
                    'updated_at' => $submitted,
                ];
            }
        }

        foreach (array_chunk($sheets, 500) as $chunk) {
            DB::table('timesheets')->insert($chunk);
        }
    }

    /**
     * A few small files in the company and project folders.
     *
     * @param  array<string, int>  $plan
     */
    private function files(array $plan, Words $words): void
    {
        $root = $this->roots->company($this->company);
        $admin = array_values(array_filter($this->people, fn (User $u) => $this->roles[$u->id] === CompanyRole::Admin))[0] ?? null;

        // Contracts are closed to everyone but the Owner and, to edit,
        // the Admin.
        $contracts = $this->createFolder->handle($root, $this->owner, $words->folder(0));
        $this->restrict->handle($contracts, $this->owner, true);

        if ($admin) {
            $this->share->handle($contracts, $this->owner, ['user_id' => $admin->id, 'level' => 'edit', 'notify' => false]);
        }

        $folders = [$root, $contracts, $this->createFolder->handle($root, $this->owner, $words->folder(2))];

        foreach (array_slice($this->projects, 0, 4) as $i => $project) {
            $folders[] = $projectRoot = $this->roots->project($project);

            if ($i === 0) {
                $folders[] = $this->createFolder->handle($projectRoot, $this->owner, $words->folder(1));
            }
        }

        for ($n = 0; $n < $plan['files']; $n++) {
            $name = $words->fileName($n);
            $this->upload->handle(
                $folders[$n % count($folders)],
                $this->owner,
                UploadedFile::fake()->createWithContent($name, $words->sentence($this->faker)),
            );
        }
    }

    /**
     * Past and upcoming meetings with their attendees' answers.
     *
     * @param  array<string, int>  $plan
     */
    private function meetings(array $plan, Words $words): void
    {
        for ($n = 0; $n < $plan['meetings']; $n++) {
            $project = $this->projects[$n % count($this->projects)];
            $members = $this->projectMembers[$project->id];
            $organizer = $members[0];
            $starts = now()->startOfDay()->addDays(mt_rand(-30, 21))->setTime(mt_rand(9, 15), mt_rand(0, 1) * 30);
            $past = $starts->isPast();

            $meeting = Meeting::query()->forceCreate([
                'company_id' => $this->company->id,
                'project_id' => $project->id,
                'organizer_id' => $organizer,
                'title' => $words->meeting($n),
                'starts_at' => $starts,
                'ends_at' => $starts->copy()->addMinutes(15 * mt_rand(2, 4)),
                'provider' => $n % 2 === 0 ? 'link' : 'in_person',
                'location' => $n % 2 === 0 ? null : $words->room(),
                'join_url' => $n % 2 === 0 ? 'https://meet.example.com/'.Str::lower(Str::random(10)) : null,
                'status' => 'scheduled',
                'uid' => (string) Str::uuid(),
                'minutes' => $past ? $words->sentence($this->faker) : null,
            ]);

            foreach ($members as $userId) {
                MeetingAttendee::query()->create([
                    'company_id' => $this->company->id,
                    'meeting_id' => $meeting->id,
                    'user_id' => $userId,
                    'response' => $userId === $organizer ? 'accepted' : $this->faker->randomElement(['accepted', 'accepted', 'tentative', 'declined', 'pending']),
                    'attended' => $past ? mt_rand(0, 4) > 0 : null,
                ]);
            }

            // Its agenda, and what it left people to do.
            $agenda = array_slice($words->agenda(), $n % 3, mt_rand(2, 3));
            DB::table('meeting_agenda_items')->insert(array_map(fn (string $title, int $i) => [
                'company_id' => $this->company->id,
                'meeting_id' => $meeting->id,
                'title' => $title,
                'duration_minutes' => [5, 10, 15][($n + $i) % 3],
                'position' => $i,
                'created_at' => $starts->subDays(1),
                'updated_at' => $starts->subDays(1),
            ], $agenda, array_keys($agenda)));

            if ($past) {
                $actions = [];

                for ($a = 0, $count = mt_rand(1, 2); $a < $count; $a++) {
                    $actions[] = [
                        'company_id' => $this->company->id,
                        'meeting_id' => $meeting->id,
                        'title' => $words->actionItem($n + $a),
                        'assignee_id' => $members[array_rand($members)],
                        'due_on' => $starts->addDays(7)->toDateString(),
                        'created_by' => $organizer,
                        'created_at' => $meeting->ends_at,
                        'updated_at' => $meeting->ends_at,
                    ];
                }

                DB::table('meeting_action_items')->insert($actions);
            }
        }
    }

    /**
     * Project rooms, a public room, a few direct messages and their
     * history.
     *
     * @param  array<string, int>  $plan
     */
    private function chat(array $plan, Words $words): void
    {
        $chats = [];

        foreach ($this->projects as $project) {
            $room = $this->chatRooms->forProject($project);

            foreach ($this->projectMembers[$project->id] as $userId) {
                $this->chatRooms->join($room, $userId);
            }

            $chats[] = [$room, $this->projectMembers[$project->id]];
        }

        $staff = array_values(array_filter($this->people, fn (User $u) => $this->roles[$u->id] !== CompanyRole::Guest));
        $general = Conversation::query()->create([
            'company_id' => $this->company->id,
            'type' => ConversationType::Room,
            'name' => $words->generalRoom(),
            'visibility' => RoomVisibility::Public,
            'created_by' => $this->owner->id,
        ]);

        foreach ($staff as $user) {
            $this->chatRooms->join($general, $user->id, $user->id === $this->owner->id ? ChatRole::Moderator : ChatRole::Member);
        }

        $chats[] = [$general, array_map(fn (User $u) => $u->id, $staff)];

        foreach (array_slice($staff, 1, 4) as $user) {
            $direct = Conversation::query()->create([
                'company_id' => $this->company->id,
                'type' => ConversationType::Direct,
                'direct_key' => Conversation::directKey($this->owner->id, $user->id),
                'created_by' => $this->owner->id,
            ]);
            $this->chatRooms->join($direct, $this->owner->id);
            $this->chatRooms->join($direct, $user->id);
            $chats[] = [$direct, [$this->owner->id, $user->id]];
        }

        // When each message was sent, from the newest back: short bursts of
        // four a few minutes apart, with hours between them, so the oldest
        // message always comes first.
        $minutes = [];
        $ago = 0;

        for ($n = $plan['messages'] - 1; $n >= 0; $n--) {
            $ago += $n % 4 === 3 ? mt_rand(60, 300) : mt_rand(1, 6);
            $minutes[$n] = $ago;
        }

        $rows = [];
        $last = [];

        for ($n = 0; $n < $plan['messages']; $n++) {
            [$conversation, $members] = $chats[intdiv($n, 4) % count($chats)];
            $at = now()->subMinutes($minutes[$n]);
            $rows[] = [
                'company_id' => $this->company->id,
                'conversation_id' => $conversation->id,
                'user_id' => $members[array_rand($members)],
                'body' => $words->message($this->faker),
                'mentions_room' => false,
                'reply_count' => 0,
                'created_at' => $at,
                'updated_at' => $at,
            ];
            $last[$conversation->id] = $at;
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('messages')->insert($chunk);
        }

        foreach ($last as $id => $at) {
            DB::table('conversations')->where('id', $id)->update(['last_message_at' => $at]);
        }

        // Reactions on one message in five, from others in the chat.
        $people = [];
        $reactions = [];

        foreach ($chats as [$conversation, $members]) {
            $people[$conversation->id] = $members;
        }

        foreach (DB::table('messages')->where('company_id', $this->company->id)->orderBy('id')->get(['id', 'conversation_id', 'user_id', 'created_at']) as $k => $message) {
            if ($k % 5 !== 2) {
                continue;
            }

            $others = array_values(array_diff($people[$message->conversation_id] ?? [], [$message->user_id]));

            foreach ($this->pick($others, mt_rand(1, 3)) as $i => $userId) {
                $reactions[] = [
                    'message_id' => $message->id,
                    'user_id' => $userId,
                    'emoji' => MessageReaction::EMOJIS[($k + $i) % 5],
                    'created_at' => $message->created_at,
                ];
            }
        }

        foreach (array_chunk($reactions, 500) as $chunk) {
            DB::table('message_reactions')->insert($chunk);
        }

        // People have read most of it; the last few messages stay unread.
        $readUpTo = (int) DB::table('messages')->where('company_id', $this->company->id)->orderByDesc('id')->skip(5)->value('id');
        DB::table('conversation_members')->where('company_id', $this->company->id)->update([
            'last_read_message_id' => $readUpTo,
            // In the chat since before its first message, so theirs count as seen.
            'created_at' => now()->subMinutes($minutes[0] + 1),
        ]);
    }

    /**
     * Two custom roles (T-509), each given to a Member who isn't one of
     * the sign-in accounts.
     */
    private function customRoles(Words $words): void
    {
        $permissions = [
            ['reports.view', 'timesheets.manage', 'clients.manage'],
            ['projects.create', 'projects.view-all', 'teams.manage', 'meetings.manage'],
        ];
        $members = array_values(array_filter(
            $this->people,
            fn (User $u) => $this->roles[$u->id] === CompanyRole::Member && ! in_array($u->id, $this->featured, true),
        ));
        $owner = $this->membership($this->owner->id);

        foreach ($words->customRoles() as $i => [$name, $description]) {
            $role = $this->manageRoles->create($this->owner, ['name' => $name, 'description' => $description, 'permissions' => $permissions[$i] ?? []]);

            if (isset($members[$i])) {
                $this->updateMember->handle($this->membership($members[$i]->id), $owner, ['custom_role_id' => $role->id]);
            }
        }
    }

    /**
     * A client for every three projects. Half the projects have one, and
     * their time is billable by default.
     */
    private function clients(Words $words): void
    {
        $count = max(1, intdiv(count($this->projects), 3));
        $clients = [];

        for ($n = 0; $n < $count; $n++) {
            $clients[] = $this->manageClients->create($this->company, [
                'name' => $words->client($n),
                'contact_name' => $this->faker->name(),
                'contact_email' => 'contact@client'.($n + 1).'.example',
                'notes' => mt_rand(0, 1) === 1 ? $words->sentence($this->faker) : null,
            ]);
        }

        foreach ($this->projects as $i => $project) {
            $client = $i % 2 === 0 ? $clients[intdiv($i, 2) % $count] : null;
            $project->forceFill(['client_id' => $client?->id, 'billable' => $client !== null])->save();
            $this->billable[$project->id] = $client !== null;
        }
    }

    /**
     * Two-week sprints on two projects in three (T-501): four behind, for
     * the velocity, one running for six days, with its burndown, and one
     * planned. The latest finished tasks are spread over the sprints
     * behind.
     */
    private function sprints(Words $words): void
    {
        $today = now()->startOfDay();
        $running = $today->subDays(6);

        foreach ($this->projects as $i => $project) {
            if ($i % 3 === 2 || $project->archived_at !== null) {
                continue;
            }

            $done = TaskStatus::query()->where('project_id', $project->id)->get()->first(fn (TaskStatus $s) => $s->category === StatusCategory::Done);
            $tasks = DB::table('tasks')->where('project_id', $project->id)->whereNull('parent_id')->orderBy('number')->get(['id', 'story_points', 'completed_at', 'created_at']);

            // A team that runs sprints estimates its work.
            foreach ($tasks as $task) {
                if ($task->story_points === null) {
                    $task->story_points = [1, 2, 3, 5, 8][mt_rand(0, 4)];
                    DB::table('tasks')->where('id', $task->id)->update(['story_points' => $task->story_points]);
                }
            }

            $closed = $tasks->whereNotNull('completed_at')->sortBy('completed_at')->values();
            $open = $tasks->whereNull('completed_at')->values();
            $slice = max(1, intdiv($closed->count(), 4));
            $recent = $closed->slice(max(0, $closed->count() - 4 * $slice))->values();
            $number = 0;

            for ($k = 4; $k >= 1; $k--) {
                $start = $running->subWeeks(2 * $k);
                $chunk = $recent->slice((4 - $k) * $slice, $slice);
                $finished = [];

                foreach ($chunk as $task) {
                    $day = $start->addDays(mt_rand(1, 12));
                    $created = CarbonImmutable::parse($task->created_at);
                    DB::table('tasks')->where('id', $task->id)->update([
                        'completed_at' => $day->setTime(mt_rand(10, 17), 0),
                        'created_at' => $created->gt($day) ? $day->subDays(mt_rand(3, 10)) : $created,
                    ]);
                    $finished[$day->toDateString()][] = (int) $task->story_points;
                }

                $points = (int) $chunk->sum('story_points');
                $carry = $points > 0 && mt_rand(0, 3) > 0 ? [2, 3, 5][mt_rand(0, 2)] : 0;
                $totals = [
                    'committed_points' => $points + $carry,
                    'committed_tasks' => $chunk->count() + ($carry > 0 ? 1 : 0),
                    'completed_points' => $points,
                    'completed_tasks' => $chunk->count(),
                ];
                $sprint = $this->sprint($project, ++$number, $words, SprintStatus::Completed, $start, $totals);
                $this->inSprint($chunk->pluck('id')->all(), $sprint);
                $this->burn($sprint, $start, $start->addDays(13), $totals['committed_points'], $totals['committed_tasks'], $finished);
            }

            // The running sprint: some of each column, a third of it done.
            $size = min($open->count(), $slice + 2);
            $step = max(1, intdiv($open->count(), max(1, $size)));
            $current = $open->filter(fn ($task, int $n) => $n % $step === 0)->take($size)->values();
            $rest = $open->reject(fn ($task) => $current->contains('id', $task->id))->values();
            $sprint = $this->sprint($project, ++$number, $words, SprintStatus::Active, $running, [
                'committed_points' => (int) $current->sum('story_points'),
                'committed_tasks' => $current->count(),
            ]);
            $this->inSprint($current->pluck('id')->all(), $sprint);
            $finished = [];

            foreach ($done ? $current->take(intdiv($size, 3)) : [] as $task) {
                $day = $running->addDays(mt_rand(0, 5));
                DB::table('tasks')->where('id', $task->id)->update(['completed_at' => $day->setTime(mt_rand(10, 17), 0), 'status_id' => $done?->id]);
                $finished[$day->toDateString()][] = (int) $task->story_points;
            }

            $this->burn($sprint, $running, $today->subDay(), (int) $current->sum('story_points'), $current->count(), $finished);

            // And the next one, planned.
            $next = $this->sprint($project, ++$number, $words, SprintStatus::Planned, $running->addWeeks(2));
            $this->inSprint($rest->take(max(2, $slice))->pluck('id')->all(), $next);

            $this->progress->handle($project->id);
        }
    }

    /**
     * @param  array<string, mixed>  $totals
     */
    private function sprint(Project $project, int $number, Words $words, SprintStatus $status, CarbonInterface $start, array $totals = []): int
    {
        return (int) DB::table('sprints')->insertGetId([
            'company_id' => $this->company->id,
            'project_id' => $project->id,
            'name' => $words->sprintName($number),
            'goal' => $words->sprintGoal($number + $project->id),
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->addDays(13)->toDateString(),
            'status' => $status->value,
            'started_at' => $status === SprintStatus::Planned ? null : $start->setTime(9, 30),
            'completed_at' => $status === SprintStatus::Completed ? $start->addDays(13)->setTime(16, 0) : null,
            'created_by' => $this->projectMembers[$project->id][0],
            'created_at' => $start->subDays(2),
            'updated_at' => $start->subDays(2),
            ...$totals,
        ]);
    }

    /**
     * Puts top-level tasks and their subtasks in a sprint.
     *
     * @param  array<int, mixed>  $ids
     */
    private function inSprint(array $ids, int $sprint): void
    {
        if ($ids !== []) {
            DB::table('tasks')->where(fn ($q) => $q->whereIn('id', $ids)->orWhereIn('parent_id', $ids))->update(['sprint_id' => $sprint]);
        }
    }

    /**
     * A sprint's daily readings for its burndown, from what was finished
     * each day.
     *
     * @param  array<string, array<int, int>>  $finished  day => points of each task finished that day
     */
    private function burn(int $sprint, CarbonInterface $from, CarbonInterface $to, int $points, int $tasks, array $finished): void
    {
        $rows = [];
        $pointsLeft = $points;
        $tasksLeft = $tasks;

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            foreach ($finished[$day->toDateString()] ?? [] as $done) {
                $pointsLeft -= $done;
                $tasksLeft--;
            }

            $rows[] = [
                'company_id' => $this->company->id,
                'sprint_id' => $sprint,
                'day' => $day->toDateString(),
                'total_points' => $points,
                'remaining_points' => max(0, $pointsLeft),
                'total_tasks' => $tasks,
                'remaining_tasks' => max(0, $tasksLeft),
                'created_at' => $day->setTime(23, 0),
                'updated_at' => $day->setTime(23, 0),
            ];
        }

        if ($rows !== []) {
            DB::table('sprint_snapshots')->insert($rows);
        }
    }

    /**
     * Three milestones on each running project: one behind, two ahead,
     * each with the tasks due before it.
     */
    private function milestones(Words $words): void
    {
        foreach ($this->projects as $project) {
            if ($project->archived_at !== null) {
                continue;
            }

            $lead = $this->personById($this->projectMembers[$project->id][0]);
            $previous = null;

            foreach ([-20, 14, 45] as $n => $days) {
                $due = now()->startOfDay()->addDays($days + mt_rand(-3, 3))->toDateString();
                $milestone = $this->manageMilestones->create($project, $lead, [
                    'name' => $words->milestone($n),
                    'description' => $n === 0 ? null : $words->sentence($this->faker),
                    'due_on' => $due,
                ]);
                $ids = DB::table('tasks')
                    ->where('project_id', $project->id)
                    ->whereNull('parent_id')
                    ->whereNotNull('due_on')
                    ->when($previous, fn ($q) => $q->where('due_on', '>', $previous))
                    ->where('due_on', '<=', $due)
                    ->orderBy('due_on')
                    ->limit(8)
                    ->pluck('id')
                    ->all();

                if ($ids !== []) {
                    DB::table('tasks')->where(fn ($q) => $q->whereIn('id', $ids)->orWhereIn('parent_id', $ids))->update(['milestone_id' => $milestone->id]);
                }

                $previous = $due;
            }
        }
    }

    /**
     * Comments on a quarter of the tasks. Some mention someone, who finds
     * it in their notifications; a few are internal, on projects a Guest
     * can see. Then the notifications of tasks given out lately.
     */
    private function comments(Words $words): void
    {
        $names = [];

        foreach ($this->people as $user) {
            $names[$user->id] = $user->name;
        }

        $guests = array_keys(array_filter($this->roles, fn (CompanyRole $role) => $role === CompanyRole::Guest));
        $withGuests = DB::table('project_user')->whereIn('user_id', $guests)->pluck('project_id')->map(fn ($id) => (int) $id)->all();
        $rows = [];
        $mentions = [];

        foreach ($this->projects as $project) {
            $members = $this->projectMembers[$project->id];
            $tasks = DB::table('tasks')->where('project_id', $project->id)->whereNull('parent_id')->orderBy('number')->get(['id', 'number', 'title', 'created_at']);

            foreach ($tasks as $n => $task) {
                if ($n % 4 !== 1) {
                    continue;
                }

                $at = CarbonImmutable::parse($task->created_at);

                for ($k = 0, $count = mt_rand(1, 3); $k < $count; $k++) {
                    $at = $at->addHours(mt_rand(2, 72));

                    if ($at->isFuture()) {
                        break;
                    }

                    $author = $members[array_rand($members)];
                    $others = array_values(array_diff($members, [$author]));
                    $mention = $others !== [] && mt_rand(0, 3) === 0 ? $others[array_rand($others)] : null;
                    $body = ($mention ? '@'.$names[$mention].' ' : '').$words->comment($this->faker);
                    $rows[] = [
                        'company_id' => $this->company->id,
                        'project_id' => $project->id,
                        'task_id' => $task->id,
                        'user_id' => $author,
                        'body' => $body,
                        'internal' => in_array($project->id, $withGuests, true) && mt_rand(0, 4) === 0,
                        'created_at' => $at,
                        'updated_at' => $at,
                    ];
                    $mentions[] = $mention ? [
                        'user_id' => $mention,
                        'data' => [
                            'company_id' => $this->company->id,
                            'task_id' => $task->id,
                            'project_key' => $project->key,
                            'number' => $task->number,
                            'title' => $task->title,
                            'by' => $names[$author],
                            'excerpt' => Str::limit($body, 140),
                        ],
                        'at' => $at,
                    ] : null;
                }
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('comments')->insert($chunk);
        }

        $ids = DB::table('comments')->where('company_id', $this->company->id)->orderBy('id')->pluck('id')->all();
        $tagged = [];
        $bell = [];

        foreach ($mentions as $k => $mention) {
            if ($mention === null || ! isset($ids[$k])) {
                continue;
            }

            $tagged[] = ['comment_id' => $ids[$k], 'user_id' => $mention['user_id']];
            $bell[] = $this->notification('comment.mentioned', $mention['user_id'], ['comment_id' => $ids[$k], ...$mention['data']], $mention['at']);
        }

        foreach (array_chunk($tagged, 500) as $chunk) {
            DB::table('comment_mentions')->insert($chunk);
        }

        // Tasks given out in the last two weeks.
        $assigned = DB::table('tasks')
            ->join('task_user', 'task_user.task_id', '=', 'tasks.id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->where('tasks.company_id', $this->company->id)
            ->whereNull('tasks.completed_at')
            ->where('tasks.created_at', '>=', now()->subDays(14))
            ->whereColumn('task_user.user_id', '!=', 'tasks.created_by')
            ->get(['tasks.id', 'tasks.number', 'tasks.title', 'tasks.created_by', 'tasks.created_at', 'task_user.user_id', 'projects.key']);

        foreach ($assigned as $task) {
            $bell[] = $this->notification('task.assigned', (int) $task->user_id, [
                'company_id' => $this->company->id,
                'task_id' => $task->id,
                'project_key' => $task->key,
                'number' => $task->number,
                'title' => $task->title,
                'by' => $names[(int) $task->created_by] ?? null,
            ], CarbonImmutable::parse($task->created_at));
        }

        foreach (array_chunk($bell, 500) as $chunk) {
            DB::table('notifications')->insert($chunk);
        }
    }

    /**
     * A row for the notifications table, as the app stores them. Older
     * ones are read; none waits for the email digest.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function notification(string $type, int $userId, array $data, CarbonInterface $at): array
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => $type,
            'notifiable_type' => (new User)->getMorphClass(),
            'notifiable_id' => $userId,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'read_at' => $at->lt(now()->subDays(3)) ? $at->addHours(3) : null,
            'emailed_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ];
    }

    /**
     * The audit log's history of people joining, and two invitations
     * still waiting for an answer.
     */
    private function history(Words $words): void
    {
        // This year's and next year's holidays, added by the Owner a while back.
        $year = (int) now()->year;

        foreach ([$year, $year + 1] as $y) {
            foreach ($words->holidays() as [$month, $day, $days, $name]) {
                $starts = CarbonImmutable::create($y, $month, $day);

                if ($starts) {
                    $this->manageHolidays->add($this->company, $this->owner, [
                        'name' => $name,
                        'starts_on' => $starts->toDateString(),
                        'ends_on' => $starts->addDays($days - 1)->toDateString(),
                    ]);
                }
            }
        }

        DB::table('audit_logs')->where('company_id', $this->company->id)->where('action', 'holiday.added')
            ->update(['created_at' => now()->subDays(40)]);

        foreach ([1, 2] as $n) {
            DB::table('invitations')->insert([
                'company_id' => $this->company->id,
                'email' => "invite{$n}@company{$this->index}.test",
                'name' => $this->faker->name(),
                'role' => CompanyRole::Member->value,
                'token_hash' => hash('sha256', Str::random(40)),
                'invited_by' => $this->owner->id,
                'expires_at' => now()->addDays(4 + $n),
                'created_at' => now()->subDays(3 - $n),
                'updated_at' => now()->subDays(3 - $n),
            ]);
        }
    }

    private function membership(int $userId): Membership
    {
        return Membership::query()->where('company_id', $this->company->id)->where('user_id', $userId)->firstOrFail();
    }

    private function personById(int $id): User
    {
        foreach ($this->people as $user) {
            if ($user->id === $id) {
                return $user;
            }
        }

        return $this->owner;
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $items
     * @return array<int, T>
     */
    private function pick(array $items, int $count): array
    {
        if ($count <= 0 || $items === []) {
            return [];
        }

        $keys = (array) array_rand($items, min($count, count($items)));

        return array_map(fn ($key) => $items[$key], $keys);
    }
}
