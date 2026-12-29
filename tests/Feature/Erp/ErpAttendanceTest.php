<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Holiday;
use App\Domain\Erp\Models\AttendanceEntry;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Queries\AttendanceSheet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/ErpHelpers.php';

/*
| Attendance: the clock, what each day of a month counts as, and who
| corrects it. Sunday to Thursday, 9:00 to 17:00, in the company's zone.
*/

beforeEach(function () {
    Notification::fake();
    // A Sunday, 9:05 in Cairo.
    $this->travelTo(CarbonImmutable::parse('2027-02-07 09:05', 'Africa/Cairo'));
});

/**
 * @return array{0: User, 1: Company, 2: User, 3: User} Owner, company, manager and their report
 */
function attendanceCompany(): array
{
    [$owner, $company] = erpCompany();
    $company->update(['work_week' => [7, 1, 2, 3, 4], 'timezone' => 'Africa/Cairo']);
    [$manager] = memberOf($company, CompanyRole::Member);
    [$person] = memberOf($company, CompanyRole::Member);
    DB::table('company_user')->where('company_id', $company->id)->update(['joined_at' => '2027-01-01']);
    DB::table('company_user')->where('company_id', $company->id)->where('user_id', $person->id)->update(['manager_id' => $manager->id]);
    inCompany($company, fn () => ErpSettings::query()->firstOrFail()->update(['attendance_from' => '2027-02-07']));

    return [$owner, $company, $manager, $person];
}

/**
 * @return array{days: Collection<string, array<string, mixed>>, totals: array<string, int|float>}
 */
function attendanceOf(Company $company, User $user, string $month = '2027-02'): array
{
    $people = $company->memberships()->where('user_id', $user->id)->get();
    $sheet = inCompany($company, fn () => app(AttendanceSheet::class)->month($company, $people, $month)[$user->id]);

    return ['days' => collect($sheet['days'])->keyBy('day'), 'totals' => $sheet['totals']];
}

it('clocks in and out, more than once a day', function () {
    [, $company, , $person] = attendanceCompany();
    $this->actingAs($person);

    $this->post(route('erp.attendance.out', $company))->assertSessionHasErrors('attendance');
    $this->post(route('erp.attendance.in', $company))->assertSessionHasNoErrors();
    $this->post(route('erp.attendance.in', $company))->assertSessionHasErrors('attendance');
    $this->get(route('erp.attendance.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->component('erp/attendance')->where('open.in', '09:05')->where('reviews', false)->where('person.can_edit', false));
    $this->travelTo(CarbonImmutable::parse('2027-02-07 13:05', 'Africa/Cairo'));
    $this->post(route('erp.attendance.out', $company))->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2027-02-07 14:00', 'Africa/Cairo'));
    $this->post(route('erp.attendance.in', $company));
    $this->travelTo(CarbonImmutable::parse('2027-02-07 17:30', 'Africa/Cairo'));
    $this->post(route('erp.attendance.out', $company));

    $sheet = attendanceOf($company, $person);
    expect($sheet['days']['2027-02-07'])->status->toBe('present')->seconds->toBe((int) (7.5 * 3600))->entries->toHaveCount(2)
        ->and($sheet['totals'])->toMatchArray(['present' => 1, 'late' => 0, 'absent' => 0.0]);
});

it('leaves a forgotten day open for its manager, and starts the next one', function () {
    [, $company, $manager, $person] = attendanceCompany();
    $this->actingAs($person)->post(route('erp.attendance.in', $company));
    $this->travelTo(CarbonImmutable::parse('2027-02-08 09:20', 'Africa/Cairo'));

    $this->post(route('erp.attendance.out', $company))->assertSessionHasErrors('attendance');
    $this->post(route('erp.attendance.in', $company))->assertSessionHasNoErrors();
    $sheet = attendanceOf($company, $person);
    expect($sheet['totals']['forgotten'])->toBe(1)
        // 20 minutes after nine, with 15 allowed.
        ->and($sheet['days']['2027-02-08'])->status->toBe('late')->late_minutes->toBe(20);

    $entry = AttendanceEntry::query()->oldest('id')->firstOrFail();
    $times = ['day' => '2027-02-07', 'in' => '09:05', 'out' => '17:00', 'note' => 'نسي الانصراف'];
    // Nobody corrects their own.
    $this->put(route('erp.attendance.update', [$company, $entry]), $times)->assertForbidden();
    $this->delete(route('erp.attendance.destroy', [$company, $entry]))->assertForbidden();
    $this->post(route('erp.attendance.store', $company), ['user_id' => $person->id, ...$times])->assertSessionHasErrors('user_id');

    $this->actingAs($manager)->put(route('erp.attendance.update', [$company, $entry]), $times)->assertSessionHasNoErrors();
    expect(attendanceOf($company, $person)['totals']['forgotten'])->toBe(0)
        ->and($entry->refresh())->edited_by->toBe($manager->id)->out_at->toIso8601String()->toBe('2027-02-07T15:00:00+00:00')
        ->and(AuditLog::query()->latest('id')->value('action'))->toBe('erp.attendance_saved');
});

it('checks the times a manager writes', function () {
    [$owner, $company, $manager, $person] = attendanceCompany();
    [$peer] = memberOf($company, CompanyRole::Member);
    $this->actingAs($manager);
    $write = fn (array $data) => $this->post(route('erp.attendance.store', $company), ['user_id' => $person->id, 'day' => '2027-02-04', 'in' => '09:00', 'out' => '17:00', ...$data]);

    $write([])->assertSessionHasNoErrors();
    $write(['in' => '16:00', 'out' => '18:00'])->assertSessionHasErrors('in');
    $write(['day' => '2027-02-07', 'in' => '09:00', 'out' => '17:00'])->assertSessionHasErrors('out');
    $write(['in' => '9 am'])->assertSessionHasErrors('in');
    $write(['user_id' => $peer->id])->assertSessionHasErrors('user_id');
    // A night shift ends the day after.
    $write(['in' => '22:00', 'out' => '06:00'])->assertSessionHasNoErrors();
    expect(AttendanceEntry::query()->latest('id')->firstOrFail()->seconds())->toBe(8 * 3600);

    $entry = AttendanceEntry::query()->latest('id')->firstOrFail();
    $this->actingAs($peer)->delete(route('erp.attendance.destroy', [$company, $entry]))->assertForbidden();
    $this->actingAs($owner)->delete(route('erp.attendance.destroy', [$company, $entry]))->assertSessionHasNoErrors();
    expect(AttendanceEntry::query()->count())->toBe(1);
});

it('knows an absence from a day off, a holiday, leave and days before it began', function () {
    [$owner, $company, , $person] = attendanceCompany();
    inCompany($company, fn () => Holiday::query()->create(['name' => 'عطلة', 'starts_on' => '2027-02-09', 'ends_on' => '2027-02-09']));
    $type = inCompany($company, fn () => LeaveType::query()->oldest('id')->firstOrFail());
    $this->actingAs($owner)->post(route('erp.leave.store', $company), ['user_id' => $person->id, 'leave_type_id' => $type->id, 'starts_on' => '2027-02-10', 'ends_on' => '2027-02-10'])->assertSessionHasNoErrors();
    $this->post(route('erp.leave.store', $company), ['user_id' => $person->id, 'leave_type_id' => $type->id, 'starts_on' => '2027-02-11', 'ends_on' => '2027-02-11', 'part' => 'morning'])->assertSessionHasNoErrors();
    // In at noon, after a morning's leave.
    $this->post(route('erp.attendance.store', $company), ['user_id' => $person->id, 'day' => '2027-02-04', 'in' => '09:00', 'out' => '17:00']);
    $this->travelTo(CarbonImmutable::parse('2027-02-14 12:00', 'Africa/Cairo'));
    $this->post(route('erp.attendance.store', $company), ['user_id' => $person->id, 'day' => '2027-02-11', 'in' => '13:00', 'out' => '17:00'])->assertSessionHasNoErrors();

    $sheet = attendanceOf($company, $person);
    expect($sheet['days']->map(fn (array $d) => $d['status'])->only(['2027-02-03', '2027-02-04', '2027-02-07', '2027-02-09', '2027-02-10', '2027-02-11', '2027-02-12', '2027-02-14', '2027-02-15'])->all())->toBe([
        '2027-02-03' => 'untracked', '2027-02-04' => 'present', '2027-02-07' => 'absent', '2027-02-09' => 'holiday',
        '2027-02-10' => 'leave', '2027-02-11' => 'present', '2027-02-12' => 'off', '2027-02-14' => 'upcoming', '2027-02-15' => 'upcoming',
    ])->and($sheet['totals'])->toMatchArray(['present' => 2, 'absent' => 2.0, 'leave' => 1.5, 'late' => 0])
        // An Owner is never absent.
        ->and(attendanceOf($company, $owner)['totals']['absent'])->toBe(0.0);
});

it('gives managers their team’s month and a file of it', function () {
    [$owner, $company, $manager, $person] = attendanceCompany();
    $this->actingAs($person)->post(route('erp.attendance.in', $company));

    $this->get(route('erp.attendance.export', $company))->assertForbidden();
    $this->get(route('erp.attendance.index', [$company, 'view' => 'team']))->assertInertia(fn (AssertableInertia $page) => $page->where('filters.view', 'mine')->where('team', null));
    $this->actingAs($manager)->get(route('erp.attendance.index', [$company, 'view' => 'team']))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('team', 1)->where('team.0.person.id', $person->id)->where('team.0.today.status', 'present')->where('sheet', null));
    $this->get(route('erp.attendance.index', [$company, 'view' => 'team', 'user' => $person->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('person.id', $person->id)->where('person.can_edit', true)->has('sheet.days', 28));
    $this->get(route('erp.attendance.index', [$company, 'view' => 'team', 'user' => $owner->id]))->assertNotFound();

    $csv = $this->get(route('erp.attendance.export', [$company, 'month' => '2027-02']))->assertOk()->streamedContent();
    expect($csv)->toContain($person->name)->not->toContain($owner->name);
});

it('turns off, and starts again from the day it’s back on', function () {
    [$owner, $company, $manager, $person] = attendanceCompany();
    $this->actingAs($manager)->put(route('erp.attendance.settings', $company), ['enabled' => false, 'late_grace_minutes' => 5])->assertForbidden();
    $this->actingAs($owner)->put(route('erp.attendance.settings', $company), ['enabled' => false, 'late_grace_minutes' => 5])->assertSessionHasNoErrors();
    $this->actingAs($person)->post(route('erp.attendance.in', $company))->assertSessionHasErrors('attendance');

    $this->travelTo(CarbonImmutable::parse('2027-02-10 09:07', 'Africa/Cairo'));
    $this->actingAs($owner)->put(route('erp.attendance.settings', $company), ['enabled' => true, 'late_grace_minutes' => 5])->assertSessionHasNoErrors();
    $this->actingAs($person)->post(route('erp.attendance.in', $company))->assertSessionHasNoErrors();
    $sheet = attendanceOf($company, $person);
    expect($sheet['days']['2027-02-08']['status'])->toBe('untracked')->and($sheet['days']['2027-02-10'])->status->toBe('late')->late_minutes->toBe(7);
});

it('opens on a page of the person’s own', function () {
    [$owner, $company, $manager, $person] = attendanceCompany();
    $this->actingAs($person)->get(route('erp.index', $company))->assertRedirect(route('erp.me', $company));
    $this->get(route('erp.me', $company))->assertInertia(fn (AssertableInertia $page) => $page->component('erp/me')
        ->where('mine.attendance.enabled', true)->where('mine.attendance.open', null)->has('mine.leave.balances')->where('mine.advances.outstanding', '0.00')->where('mine.review.leave', 0));
    $type = inCompany($company, fn () => LeaveType::query()->oldest('id')->firstOrFail());
    $this->post(route('erp.leave.store', $company), ['leave_type_id' => $type->id, 'starts_on' => '2027-02-10', 'ends_on' => '2027-02-10']);
    $this->get(route('erp.me', $company))->assertInertia(fn (AssertableInertia $page) => $page->has('mine.leave.next', 1));
    $this->actingAs($manager)->get(route('erp.me', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('mine.review.leave', 1)->where('mine.review.advances', 0));
    [$guest] = memberOf($company, CompanyRole::Guest);
    $this->actingAs($guest)->get(route('erp.me', $company))->assertNotFound();
    $this->actingAs($owner)->get(route('erp.me', $company))->assertOk();
});
