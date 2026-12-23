<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Notifications\CompanyInvitation;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

/*
| T-120: deactivating members (locked out at once, open tasks handed
| over, history kept) and inviting many people from a CSV.
*/

beforeEach(function () {
    Notification::fake();
    [$this->owner, $this->company] = memberOf();
    $this->admin = joinCompany(User::factory()->create(['name' => 'Adel Admin']), $this->company, CompanyRole::Admin);
    $this->leaver = joinCompany(User::factory()->create(['name' => 'Lina Leaver']), $this->company);
    $this->heir = joinCompany(User::factory()->create(['name' => 'Hany Heir']), $this->company);
    $this->guest = joinCompany(User::factory()->create(['name' => 'Gina Guest']), $this->company, CompanyRole::Guest);

    $this->project = makeProject($this->company, $this->owner, ['key' => 'WEB']);
    foreach ([$this->leaver, $this->heir] as $user) {
        addToProject($this->project, $user);
    }
    $this->open = makeTask($this->project, $this->owner, ['title' => 'Open', 'assignee_ids' => [$this->leaver->id]]);
    $this->shared = makeTask($this->project, $this->owner, ['title' => 'Shared', 'assignee_ids' => [$this->leaver->id, $this->heir->id]]);
    $this->closed = makeTask($this->project, $this->owner, ['title' => 'Closed', 'assignee_ids' => [$this->leaver->id]]);
    inCompany($this->company, fn () => Task::query()->whereKey($this->closed->id)->update(['completed_at' => now()]));
    inCompany($this->company, fn () => TimeEntry::query()->create([
        'company_id' => $this->company->id, 'user_id' => $this->leaver->id, 'project_id' => $this->project->id,
        'task_id' => $this->open->id, 'spent_on' => now()->toDateString(), 'duration_seconds' => 3600, 'billable' => false,
    ]));
});

function membershipOf(User $user)
{
    return test()->company->membershipFor($user);
}

function assignees(Task $task): array
{
    return DB::table('task_user')->where('task_id', $task->id)->orderBy('user_id')->pluck('user_id')->all();
}

it('locks a deactivated member out at once and hands over their open tasks', function () {
    $this->leaver->createToken('phone');
    DB::table('sessions')->insert(['id' => 'leaver-session', 'user_id' => $this->leaver->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($this->admin)->get(route('members.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page->where('openTasks.'.$this->leaver->id, 2));

    $this->actingAs($this->admin)
        ->post(route('members.deactivate', [$this->company, membershipOf($this->leaver)]), ['hand_over_to' => $this->heir->id])
        ->assertSessionHasNoErrors();

    expect(membershipOf($this->leaver))->status->toBe(MemberStatus::Deactivated)->deactivated_by->toBe($this->admin->id)
        ->and($this->leaver->tokens()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $this->leaver->id)->exists())->toBeFalse()
        ->and(assignees($this->open))->toBe([$this->heir->id])
        ->and(assignees($this->shared))->toBe([$this->heir->id])
        // Finished work keeps who did it.
        ->and(assignees($this->closed))->toBe([$this->leaver->id])
        // Their hours stay for the reports.
        ->and(TimeEntry::query()->withoutGlobalScopes()->where('user_id', $this->leaver->id)->count())->toBe(1);

    $this->actingAs($this->leaver)->get(route('company.dashboard', $this->company))->assertNotFound();

    expect(AuditLog::query()->withoutGlobalScopes()->where('action', 'member.deactivated')->first()->data)
        ->toMatchArray(['member' => 'Lina Leaver', 'tasks' => 2, 'heir' => 'Hany Heir']);

    // Reactivated: back in, with nothing handed back.
    $this->actingAs($this->admin)->post(route('members.reactivate', [$this->company, membershipOf($this->leaver)]))->assertSessionHasNoErrors();
    expect(membershipOf($this->leaver)->status)->toBe(MemberStatus::Active);
    $this->actingAs($this->leaver)->get(route('company.dashboard', $this->company))->assertOk();
});

it('keeps the last owner, oneself and higher roles from being deactivated', function () {
    $this->actingAs($this->owner)->post(route('members.deactivate', [$this->company, membershipOf($this->owner)]))
        ->assertSessionHasErrors('member');
    $this->actingAs($this->admin)->post(route('members.deactivate', [$this->company, membershipOf($this->owner)]))
        ->assertSessionHasErrors('member');
    $this->actingAs($this->leaver)->post(route('members.deactivate', [$this->company, membershipOf($this->heir)]))
        ->assertForbidden();

    // Tasks go only to an active member who isn't a guest.
    [$stranger] = memberOf();
    foreach ([$this->guest->id, $this->leaver->id, $stranger->id] as $id) {
        $this->actingAs($this->admin)
            ->post(route('members.deactivate', [$this->company, membershipOf($this->leaver)]), ['hand_over_to' => $id])
            ->assertSessionHasErrors('hand_over_to');
    }

    expect(membershipOf($this->owner)->status)->toBe(MemberStatus::Active)
        ->and(membershipOf($this->leaver)->status)->toBe(MemberStatus::Active);

    // Without anyone to hand over to, they're just taken off their tasks.
    $this->actingAs($this->admin)->post(route('members.deactivate', [$this->company, membershipOf($this->leaver)]))->assertSessionHasNoErrors();
    expect(assignees($this->open))->toBe([]);

    // Reactivating needs a free seat.
    $this->company->forceFill(['limit_overrides' => ['max_members' => 4]])->save();
    $this->actingAs($this->admin)->post(route('members.reactivate', [$this->company, membershipOf($this->leaver)]))->assertSessionHasErrors('email');
});

it('checks a CSV row by row before anyone is invited', function () {
    inCompany($this->company, fn () => Department::query()->create(['company_id' => $this->company->id, 'name' => 'Design']));
    $csv = "البريد,الاسم,القسم,الدور\n"
        ."sara@example.test,Sara Saleh,design,مدير\n"
        ."not-an-email,Bad,,\n"
        ."SARA@example.test,Again,,\n"
        .$this->heir->email.",Hany,,\n"
        ."omar@example.test,Omar,Marketing,\n"
        ."olga@example.test,Olga,,Owner\n"
        ."pat@example.test,Pat,,Boss\n"
        ."mia@example.test,,,guest\n";

    $this->actingAs($this->admin)
        ->post(route('invitations.import.preview', $this->company), ['file' => UploadedFile::fake()->createWithContent('people.csv', $csv)])
        ->assertSessionHasNoErrors();
    $rows = session(SessionKey::FLASH_DATA)['importPreview'];

    expect(array_column($rows, 'email'))->toBe([
        'sara@example.test', 'not-an-email', 'sara@example.test', strtolower($this->heir->email),
        'omar@example.test', 'olga@example.test', 'pat@example.test', 'mia@example.test',
    ])
        ->and($rows[0])->toMatchArray(['name' => 'Sara Saleh', 'role' => 'manager', 'error' => null])
        ->and(array_column($rows, 'error'))->sequence(
            fn ($e) => $e->toBeNull(),
            fn ($e) => $e->toBe('Not a valid email address.'),
            fn ($e) => $e->toBe('This email is in the file twice.'),
            fn ($e) => $e->toBe('Already a member of the company.'),
            fn ($e) => $e->toBe('No department with this name.'),
            // An Admin can't make an Owner.
            fn ($e) => $e->toBe('You can’t give this role.'),
            fn ($e) => $e->toBe('Unknown role. Use Admin, Manager, Member or Guest.'),
            fn ($e) => $e->toBeNull(),
        );

    // Sending checks every row again and sends only the good ones.
    $this->actingAs($this->admin)
        ->post(route('invitations.import', $this->company), ['rows' => array_map(fn ($r) => array_intersect_key($r, array_flip(['email', 'name', 'department', 'role'])), $rows)])
        ->assertSessionHasNoErrors();

    $invites = Invitation::query()->withoutGlobalScopes()->orderBy('email')->get();
    expect($invites->pluck('email')->all())->toBe(['mia@example.test', 'sara@example.test'])
        ->and($invites[1])->name->toBe('Sara Saleh')->role->toBe(CompanyRole::Manager)
        ->and($invites[0]->role)->toBe(CompanyRole::Guest);
    Notification::assertSentTimes(CompanyInvitation::class, 2);
    Notification::assertSentTo(new AnonymousNotifiable, CompanyInvitation::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'sara@example.test');
});

it('reads semicolon files without a header and stops at the seat limit', function () {
    $this->company->forceFill(['limit_overrides' => ['max_members' => 6]])->save();
    $csv = "a@example.test;A\nb@example.test;B\n";

    $this->actingAs($this->owner)
        ->post(route('invitations.import.preview', $this->company), ['file' => UploadedFile::fake()->createWithContent('people.csv', $csv)])
        ->assertSessionHasNoErrors();
    $rows = session(SessionKey::FLASH_DATA)['importPreview'];

    expect(array_column($rows, 'name'))->toBe(['A', 'B'])
        ->and($rows[0]['error'])->toBeNull()
        ->and($rows[1]['error'])->toBe('Over the company’s limit of 6 members.');

    // Only people who can invite can import.
    $this->actingAs($this->leaver)
        ->post(route('invitations.import.preview', $this->company), ['file' => UploadedFile::fake()->createWithContent('people.csv', $csv)])
        ->assertForbidden();
    $this->actingAs($this->owner)
        ->post(route('invitations.import.preview', $this->company), ['file' => UploadedFile::fake()->createWithContent('people.csv', "\n\n")])
        ->assertSessionHasErrors('file');
});
