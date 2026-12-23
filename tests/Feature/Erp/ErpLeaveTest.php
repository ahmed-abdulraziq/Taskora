<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Companies\Models\Holiday;
use App\Domain\Erp\Actions\ManageErp;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Notifications\PeopleRequestReviewed;
use App\Domain\Erp\Notifications\PeopleRequestSent;
use App\Domain\Erp\Queries\LeaveBalances;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/ErpHelpers.php';

/*
| Leave: asking for it, who decides, how its days are counted and what is
| left of the balance. Sunday to Thursday are the work days.
*/

beforeEach(function () {
    Notification::fake();
    // A Wednesday.
    $this->travelTo(CarbonImmutable::parse('2027-02-10 09:00'));
});

/**
 * @return array{0: User, 1: Company, 2: User, 3: User} Owner, company, manager and their report
 */
function leaveCompany(): array
{
    [$owner, $company] = erpCompany();
    $company->update(['work_week' => [7, 1, 2, 3, 4]]);
    [$manager] = memberOf($company, CompanyRole::Member);
    [$person] = memberOf($company, CompanyRole::Member);
    DB::table('company_user')->where('company_id', $company->id)->where('user_id', $person->id)->update(['manager_id' => $manager->id]);

    return [$owner, $company, $manager, $person];
}

function leaveType(Company $company, string $name = 'Annual'): LeaveType
{
    return inCompany($company, fn () => LeaveType::query()->where('name', $name)->firstOrFail());
}

/**
 * @return array<string, mixed>
 */
function balance(Company $company, User $user, LeaveType $type, int $year = 2027): array
{
    return inCompany($company, fn () => app(LeaveBalances::class)->for([$user->id], $year)[$user->id][$type->id]);
}

it('starts with leave types in the company’s language, casual only in Egypt', function () {
    [, $company] = memberOf();
    [, $egypt] = memberOf();
    $company->update(['country' => 'SA', 'locale' => 'en']);
    $egypt->update(['country' => 'EG', 'locale' => 'ar']);

    foreach ([$company, $egypt] as $one) {
        $this->actingAs($one->memberships()->firstOrFail()->user)->post(route('erp.enable', $one))->assertRedirect();
    }

    $names = fn (Company $c) => inCompany($c, fn () => LeaveType::query()->orderBy('id')->pluck('name')->all());
    expect($names($company))->toBe(['Annual', 'Sick', 'Unpaid'])
        ->and($names($egypt))->toBe(['سنوية', 'عارضة', 'مرضية', 'بدون أجر'])
        ->and(leaveType($egypt, 'عارضة')->parent_id)->toBe(leaveType($egypt, 'سنوية')->id);
});

it('goes from a request to the manager’s approval, off the balance', function () {
    [$owner, $company, $manager, $person] = leaveCompany();
    [$peer] = memberOf($company, CompanyRole::Member);
    $annual = leaveType($company);
    inCompany($company, fn () => Holiday::query()->create(['name' => 'Founding day', 'starts_on' => '2027-02-22', 'ends_on' => '2027-02-22']));

    // Thursday to the Tuesday after: Friday and Saturday are off and
    // Monday is a holiday.
    $this->actingAs($person)->post(route('erp.leave.store', $company), ['leave_type_id' => $annual->id, 'starts_on' => '2027-02-18', 'ends_on' => '2027-02-23', 'reason' => 'سفر'])->assertSessionHasNoErrors();
    $leave = LeaveRequest::query()->firstOrFail();
    expect($leave)->halves->toBe(6)->status->toBe(LeaveStatus::Submitted)
        ->and(balance($company, $person, $annual))->toMatchArray(['total' => 21.0, 'used' => 0, 'waiting' => 3, 'left' => 18.0]);
    Notification::assertSentTo($manager, PeopleRequestSent::class);
    Notification::assertNotSentTo([$owner, $peer], PeopleRequestSent::class);

    // Neither they nor a colleague decide.
    foreach ([$person, $peer] as $user) {
        $this->actingAs($user)->post(route('erp.leave.approve', [$company, $leave]))->assertForbidden();
        $this->post(route('erp.leave.reject', [$company, $leave]), ['note' => 'x'])->assertForbidden();
    }

    $this->actingAs($peer)->post(route('erp.leave.cancel', [$company, $leave]))->assertForbidden();
    $this->get(route('erp.leave.index', [$company, 'view' => 'all']))->assertInertia(fn (AssertableInertia $page) => $page->has('requests.data', 0)->where('reviews', false));

    $this->actingAs($manager)->get(route('erp.leave.index', $company))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('erp/leave/index')->where('filters.view', 'review')->where('waiting', 1)->where('requests.data.0.can.review', true)->where('requests.data.0.left', 18)->where('runs', false)->has('people', 0));
    $this->post(route('erp.leave.approve', [$company, $leave]))->assertSessionHasNoErrors();
    $this->post(route('erp.leave.approve', [$company, $leave]))->assertSessionHasErrors('leave');

    expect(balance($company, $person, $annual))->toMatchArray(['used' => 3, 'waiting' => 0, 'left' => 18.0])
        ->and(AuditLog::query()->latest('id')->value('action'))->toBe('erp.leave_approved');
    Notification::assertSentTo($person, PeopleRequestReviewed::class, function (PeopleRequestReviewed $n) use ($person) {
        $mail = $n->toMail($person)->render();

        return $n->outcome === 'approved' && str_contains((string) $mail, '2027-02-18');
    });
});

it('gives the days back when it’s declined or cancelled', function () {
    [, $company, $manager, $person] = leaveCompany();
    $annual = leaveType($company);
    $ask = fn (string $from, string $to) => $this->actingAs($person)->post(route('erp.leave.store', $company), ['leave_type_id' => $annual->id, 'starts_on' => $from, 'ends_on' => $to])->assertSessionHasNoErrors();

    $ask('2027-02-14', '2027-02-15');
    $first = LeaveRequest::query()->latest('id')->firstOrFail();
    $this->actingAs($manager)->post(route('erp.leave.reject', [$company, $first]))->assertSessionHasErrors('note');
    $this->post(route('erp.leave.reject', [$company, $first]), ['note' => 'أسبوع تسليم'])->assertSessionHasNoErrors();
    expect(balance($company, $person, $annual)['left'])->toBe(21.0)->and($first->refresh()->review_note)->toBe('أسبوع تسليم');

    // The same days are free again; approved leave can be taken back
    // by its person until it starts, then by the manager.
    $ask('2027-02-14', '2027-02-15');
    $second = LeaveRequest::query()->latest('id')->firstOrFail();
    $this->actingAs($manager)->post(route('erp.leave.approve', [$company, $second]));
    $this->travelTo(CarbonImmutable::parse('2027-02-14 09:00'));
    $this->actingAs($person)->post(route('erp.leave.cancel', [$company, $second]))->assertSessionHasErrors('leave');
    $this->actingAs($manager)->post(route('erp.leave.cancel', [$company, $second]), ['note' => 'اتفقنا'])->assertSessionHasNoErrors();
    expect($second->refresh())->status->toBe(LeaveStatus::Cancelled)->reviewed_by->toBe($manager->id)
        ->and(balance($company, $person, $annual)['left'])->toBe(21.0);

    $ask('2027-02-24', '2027-02-24');
    $third = LeaveRequest::query()->latest('id')->firstOrFail();
    $this->post(route('erp.leave.cancel', [$company, $third]))->assertSessionHasNoErrors();
    $this->post(route('erp.leave.cancel', [$company, $third]))->assertSessionHasErrors('leave');
    expect($third->refresh())->status->toBe(LeaveStatus::Cancelled)->reviewed_by->toBeNull();
});

it('refuses days off, overlaps, old days and more than the balance', function () {
    [, $company, , $person] = leaveCompany();
    $annual = leaveType($company);
    $this->actingAs($person);
    $ask = fn (array $data) => $this->post(route('erp.leave.store', $company), ['leave_type_id' => $annual->id, ...$data]);

    $ask(['starts_on' => '2027-02-12', 'ends_on' => '2027-02-13'])->assertSessionHasErrors('starts_on');
    $ask(['starts_on' => '2026-11-01', 'ends_on' => '2026-11-01'])->assertSessionHasErrors('starts_on');
    $ask(['starts_on' => '2027-02-15', 'ends_on' => '2027-02-14'])->assertSessionHasErrors('ends_on');
    $ask(['starts_on' => '2027-02-15', 'ends_on' => '2029-02-14'])->assertSessionHasErrors('ends_on');
    $ask(['starts_on' => '2027-03-01', 'ends_on' => '2027-03-31'])->assertSessionHasErrors('leave_type_id');
    $ask(['starts_on' => '2027-03-01', 'ends_on' => '2027-03-01', 'leave_type_id' => 9999])->assertSessionHasErrors('leave_type_id');

    // Two halves fit in a day, a third doesn't.
    $ask(['starts_on' => '2027-02-16', 'ends_on' => '2027-02-18', 'part' => 'morning'])->assertSessionHasNoErrors();
    $ask(['starts_on' => '2027-02-16', 'ends_on' => '2027-02-16', 'part' => 'morning'])->assertSessionHasErrors('starts_on');
    $ask(['starts_on' => '2027-02-16', 'ends_on' => '2027-02-16', 'part' => 'afternoon'])->assertSessionHasNoErrors();
    $ask(['starts_on' => '2027-02-16', 'ends_on' => '2027-02-17'])->assertSessionHasErrors('starts_on');
    expect(LeaveRequest::query()->orderBy('id')->firstOrFail())->halves->toBe(1)->ends_on->toDateString()->toBe('2027-02-16')
        ->and(balance($company, $person, $annual)['left'])->toBe(20.0);

    // Each year answers for its own days.
    $ask(['starts_on' => '2027-12-26', 'ends_on' => '2028-01-06'])->assertSessionHasNoErrors();
    expect(balance($company, $person, $annual)['waiting'])->toBe(6)
        ->and(balance($company, $person, $annual, 2028)['waiting'])->toBe(5);
});

it('takes casual leave off the annual balance too', function () {
    [$owner, $company, , $person] = leaveCompany();
    $annual = leaveType($company);
    $this->actingAs($owner)->post(route('erp.leave.types.store', $company), ['name' => 'عارضة', 'yearly_days' => 7, 'parent_id' => $annual->id])->assertSessionHasNoErrors();
    $casual = leaveType($company, 'عارضة');
    $this->put(route('erp.leave.allowances.update', $company), ['user_id' => $person->id, 'leave_type_id' => $annual->id, 'year' => 2027, 'days' => 4])->assertSessionHasNoErrors();

    $this->actingAs($person)->post(route('erp.leave.store', $company), ['leave_type_id' => $casual->id, 'starts_on' => '2027-02-14', 'ends_on' => '2027-02-15'])->assertSessionHasNoErrors();
    expect(balance($company, $person, $annual)['left'])->toBe(2.0)
        // Five left of its own, but annual has only two.
        ->and(balance($company, $person, $casual)['left'])->toBe(2.0);
    $this->post(route('erp.leave.store', $company), ['leave_type_id' => $casual->id, 'starts_on' => '2027-02-21', 'ends_on' => '2027-02-23'])->assertSessionHasErrors('leave_type_id');
});

it('lets whoever runs people keep types, balances and others’ leave', function () {
    [, $company, $manager, $person] = leaveCompany();
    [$hr] = memberOf($company, CompanyRole::Member);
    $role = CustomRole::withoutGlobalScopes()->where('company_id', $company->id)->latest('id')->firstOrFail();
    expect($role->permissions)->toBe(['erp.people']);
    DB::table('company_user')->where('company_id', $company->id)->where('user_id', $hr->id)->update(['custom_role_id' => $role->id]);
    $annual = leaveType($company);
    $sick = leaveType($company, 'Sick');

    // A manager looks, but doesn't change them.
    $this->actingAs($manager)->get(route('erp.leave.balances', $company))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 1)->where('rows.0.person.id', $person->id)->where('runs', false));
    $this->post(route('erp.leave.types.store', $company), ['name' => 'x'])->assertForbidden();
    $this->put(route('erp.leave.allowances.update', $company), ['user_id' => $person->id, 'leave_type_id' => $annual->id, 'year' => 2027, 'days' => 30])->assertForbidden();
    $this->post(route('erp.leave.store', $company), ['user_id' => $person->id, 'leave_type_id' => $annual->id, 'starts_on' => '2027-02-14', 'ends_on' => '2027-02-14'])->assertForbidden();
    $this->actingAs($person)->get(route('erp.leave.balances', $company))->assertForbidden();

    $this->actingAs($hr);
    // Older than anyone may ask for themselves, and approved at once.
    $this->post(route('erp.leave.store', $company), ['user_id' => $person->id, 'leave_type_id' => $sick->id, 'starts_on' => '2026-10-04', 'ends_on' => '2026-10-05'])->assertSessionHasNoErrors();
    expect(LeaveRequest::query()->firstOrFail())->status->toBe(LeaveStatus::Approved)->user_id->toBe($person->id)->created_by->toBe($hr->id);

    $this->put(route('erp.leave.allowances.update', $company), ['user_id' => $person->id, 'leave_type_id' => $annual->id, 'year' => 2027, 'days' => 30, 'adjustment' => -2.5])->assertSessionHasNoErrors();
    expect(balance($company, $person, $annual))->toMatchArray(['yearly' => 30.0, 'adjustment' => -2.5, 'left' => 27.5]);
    // Back to the type's own days.
    $this->put(route('erp.leave.allowances.update', $company), ['user_id' => $person->id, 'leave_type_id' => $annual->id, 'year' => 2027])->assertSessionHasNoErrors();
    expect(balance($company, $person, $annual))->toMatchArray(['yearly' => 21.0, 'custom' => false]);
    // Not their own.
    $this->put(route('erp.leave.allowances.update', $company), ['user_id' => $hr->id, 'leave_type_id' => $annual->id, 'year' => 2027, 'days' => 60])->assertForbidden();
    $this->put(route('erp.leave.allowances.update', $company), ['user_id' => $person->id, 'leave_type_id' => $sick->id, 'year' => 2027, 'adjustment' => 2])->assertSessionHasErrors('adjustment');

    $this->delete(route('erp.leave.types.destroy', [$company, $sick]))->assertSessionHasErrors('type');
    $this->patch(route('erp.leave.types.update', [$company, $sick]), ['name' => 'مرضي', 'archived' => true])->assertSessionHasNoErrors();
    expect($sick->refresh()->archived_at)->not->toBeNull();
    $this->patch(route('erp.leave.types.update', [$company, $annual]), ['name' => 'x', 'parent_id' => $annual->id])->assertSessionHasErrors('parent_id');
    $this->delete(route('erp.leave.types.destroy', [$company, leaveType($company, 'Unpaid')]))->assertSessionHasNoErrors();
});

it('shows who is away on the calendar by name, and takes it off the time they had', function () {
    [$owner, $company, , $person] = leaveCompany();
    $this->actingAs($owner)->post(route('erp.leave.store', $company), ['user_id' => $person->id, 'leave_type_id' => leaveType($company)->id, 'starts_on' => '2027-02-14', 'ends_on' => '2027-02-15', 'reason' => 'موعد خاص'])->assertSessionHasNoErrors();
    [$peer] = memberOf($company, CompanyRole::Member);
    [$guest] = memberOf($company, CompanyRole::Guest);

    $month = fn (User $user, array $query = []) => $this->actingAs($user)->get(route('calendar.index', [$company, 'date' => '2027-02-10', ...$query]))->assertOk()->original->getData()['page']['props'];

    // Colleagues see who, not what for.
    $props = $month($peer);
    expect((array) $props['leave'])->toBe(['2027-02-14' => [$person->name], '2027-02-15' => [$person->name]])
        ->and((string) json_encode($props, JSON_UNESCAPED_UNICODE))->not->toContain('موعد خاص')
        ->and((array) $month($peer, ['mine' => 1])['leave'])->toBe([])
        ->and((array) $month($person, ['mine' => 1])['leave'])->toHaveCount(2)
        ->and((array) $month($guest)['leave'])->toBe([]);

    // Five work days of eight hours, less two on leave.
    DB::table('company_user')->where('company_id', $company->id)->update(['joined_at' => '2027-01-01']);
    $report = $this->actingAs($owner)->get(route('reports.index', [$company, 'from' => '2027-02-14', 'to' => '2027-02-18']))->assertOk()->original->getData()['page']['props']['report'];
    $capacity = collect($report['members'])->mapWithKeys(fn (array $m) => [$m['user']['id'] => $m['capacity_seconds']]);
    expect($capacity[$peer->id])->toBe(5 * 8 * 3600)->and($capacity[$person->id])->toBe(3 * 8 * 3600);

    inCompany($company, fn () => app(ManageErp::class)->disable($company, $owner));
    expect((array) $month($peer)['leave'])->toBe([]);
});
