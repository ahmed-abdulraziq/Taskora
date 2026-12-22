<?php

namespace Database\Seeders\Demo;

use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Enums\RoomVisibility;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Team;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Actions\UploadFile;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Projects\Actions\CalculateProjectProgress;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Actions\SetProjectMember;
use App\Domain\Projects\Models\Label;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Enums\StatusCategory;
use App\Models\User;
use Faker\Factory as Faker;
use Faker\Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds one company full of believable data, the way people would have
 * made it over a couple of months: departments and teams, employees with
 * managers, projects with tasks on their boards, two months of time
 * entries and timesheets, files, meetings and chat (T-415).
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
    ) {}

    /**
     * @param  'small'|'medium'|'large'  $size
     * @param  array{name?: string, slug?: string, owner?: User}  $options
     */
    public function build(int $index, string $size, string $locale, array $options = []): Company
    {
        $this->reset($index, $locale);
        $plan = self::SIZES[$size];
        $words = Words::for($locale);

        $this->owner = $options['owner'] ?? $this->person(0);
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

        return $this->current->runAs($this->company, function () use ($plan, $words) {
            DB::transaction(function () use ($plan, $words) {
                $this->staff($plan, $words);
                $this->buildProjects($plan, $words);
                $this->time();
                $this->files($plan, $words);
                $this->meetings($plan, $words);
                $this->chat($plan, $words);
            });

            return $this->company;
        });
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

            $this->join($this->person($n), $role, $words->jobTitle($n));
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
                'key' => $this->projectKey($name, $i),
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
    }

    private function projectKey(string $name, int $i): string
    {
        $letters = strtoupper(preg_replace('/[^A-Za-z]/', '', Str::ascii($name)) ?? '');

        return (strlen($letters) >= 2 ? substr($letters, 0, 3) : 'PRJ').$i;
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
    private function time(): void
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

            for ($day = $start->copy(); $day->lt(now()->startOfDay()); $day->addDay()) {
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
                        'note' => mt_rand(0, 3) === 0 ? $this->faker->sentence(4) : null,
                        'billable' => mt_rand(0, 2) === 0,
                        'created_at' => $day->copy()->setTime(18, 0),
                        'updated_at' => $day->copy()->setTime(18, 0),
                    ];
                    $clock->addSeconds($seconds + 600);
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
        $folders = [$this->roots->company($this->company)];

        foreach (array_slice($this->projects, 0, 4) as $project) {
            $folders[] = $this->roots->project($project);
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
            $starts = now()->startOfDay()->addDays(mt_rand(-30, 21))->setTime(mt_rand(9, 15), $this->faker->randomElement([0, 30]));
            $past = $starts->isPast();

            $meeting = Meeting::query()->forceCreate([
                'company_id' => $this->company->id,
                'project_id' => $project->id,
                'organizer_id' => $organizer,
                'title' => $words->meeting($n),
                'starts_at' => $starts,
                'ends_at' => $starts->copy()->addMinutes($this->faker->randomElement([30, 45, 60])),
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

        $rows = [];
        $last = [];

        for ($n = 0; $n < $plan['messages']; $n++) {
            [$conversation, $members] = $chats[$n % count($chats)];
            $at = now()->subMinutes(($plan['messages'] - $n) * mt_rand(20, 90));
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

        // People have read most of it; the last few messages stay unread.
        $readUpTo = (int) DB::table('messages')->where('company_id', $this->company->id)->orderByDesc('id')->skip(5)->value('id');
        DB::table('conversation_members')->where('company_id', $this->company->id)->update(['last_read_message_id' => $readUpTo]);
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

        return array_values(array_map(fn ($key) => $items[$key], $keys));
    }
}
