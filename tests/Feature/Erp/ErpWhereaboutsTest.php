<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\AttendanceEntry;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\Erp\Models\WorkPlace;
use App\Domain\Erp\Notifications\PeopleRequestReviewed;
use App\Domain\Erp\Notifications\PeopleRequestSent;
use App\Domain\Erp\Support\DeviceToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/ErpHelpers.php';

/*
| Making sure people are at work when they clock in: at a place, on a
| registered device, either or both, and from home once it's approved.
*/

const TAHRIR = ['latitude' => 30.0444, 'longitude' => 31.2357, 'accuracy' => 15];
const GIZA = ['latitude' => 29.9870, 'longitude' => 31.2118, 'accuracy' => 15];

beforeEach(function () {
    Notification::fake();
    // A Sunday, 9:05 in Cairo.
    $this->travelTo(CarbonImmutable::parse('2027-02-07 09:05', 'Africa/Cairo'));
});

/**
 * @return array{0: User, 1: Company, 2: User, 3: User} Owner, company, manager and their report
 */
function checkedCompany(string $check): array
{
    [$owner, $company] = erpCompany();
    $company->update(['work_week' => [7, 1, 2, 3, 4], 'timezone' => 'Africa/Cairo']);
    [$manager] = memberOf($company, CompanyRole::Member);
    [$person] = memberOf($company, CompanyRole::Member);
    DB::table('company_user')->where('company_id', $company->id)->where('user_id', $person->id)->update(['manager_id' => $manager->id]);
    inCompany($company, function () use ($check) {
        ErpSettings::query()->firstOrFail()->update(['attendance_from' => '2027-02-07', 'attendance_check' => $check]);
        WorkPlace::query()->create(['name' => 'المقر', 'latitude' => TAHRIR['latitude'], 'longitude' => TAHRIR['longitude'], 'radius' => 100]);
    });

    return [$owner, $company, $manager, $person];
}

function officeDevice(Company $company, ?User $for = null, bool $approved = true): string
{
    $token = DeviceToken::make();
    inCompany($company, fn () => AttendanceDevice::query()->create(['user_id' => $for?->id, 'name' => 'Reception', 'token_hash' => DeviceToken::hash($token), 'approved_at' => $approved ? now() : null]));

    return $token;
}

/**
 * @param  array<string, mixed>|null  $location
 */
function clockWith(Company $company, User $user, ?array $location = null, ?string $device = null, string $way = 'in'): TestResponse
{
    $test = test()->actingAs($user);
    $test = $device ? $test->withCookie(DeviceToken::COOKIE, $device) : $test->withCookie(DeviceToken::COOKIE, '');

    return $test->post(route('erp.attendance.'.$way, $company), $location ? ['location' => $location] : []);
}

function lastEntry(): AttendanceEntry
{
    return AttendanceEntry::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

it('takes a time in only near one of the company’s places', function () {
    [, $company, , $person] = checkedCompany('location');

    clockWith($company, $person)->assertSessionHasErrors('attendance');
    clockWith($company, $person, GIZA)->assertSessionHasErrors('attendance');
    expect(session('errors')->first('attendance'))->toContain('المقر')->toContain('6.8');
    // Too vague to say, and a phone that makes its position up.
    clockWith($company, $person, [...TAHRIR, 'accuracy' => 900])->assertSessionHasErrors('attendance');
    clockWith($company, $person, [...TAHRIR, 'mocked' => true])->assertSessionHasErrors('attendance');
    clockWith($company, $person, ['latitude' => 'x'])->assertSessionHasErrors('location.latitude');
    expect(AttendanceEntry::query()->withoutGlobalScopes()->count())->toBe(0);

    // Some 130 m away: outside, unless the position's own error covers it.
    $near = ['latitude' => 30.04557, 'longitude' => 31.2357];
    clockWith($company, $person, [...$near, 'accuracy' => 5])->assertSessionHasErrors('attendance');
    clockWith($company, $person, [...$near, 'accuracy' => 40])->assertSessionHasNoErrors();
    expect(lastEntry())->came_from->toBe('office')->work_place_id->not->toBeNull()->device_id->toBeNull();
});

it('takes a time in only on a registered device', function () {
    [, $company, $manager, $person] = checkedCompany('device');
    $shared = officeDevice($company);
    $own = officeDevice($company, $person);

    clockWith($company, $person, TAHRIR)->assertSessionHasErrors('attendance');
    clockWith($company, $person, null, DeviceToken::make())->assertSessionHasErrors('attendance');
    clockWith($company, $person, null, officeDevice($company, $person, false))->assertSessionHasErrors('attendance');
    // Someone else's own computer.
    clockWith($company, $manager, null, $own)->assertSessionHasErrors('attendance');

    clockWith($company, $manager, null, $shared)->assertSessionHasNoErrors()->assertCookie(DeviceToken::COOKIE, $shared);
    clockWith($company, $person, null, $own)->assertSessionHasNoErrors();
    expect(lastEntry())->came_from->toBe('office')->device_id->not->toBeNull()
        ->and(AttendanceDevice::query()->withoutGlobalScopes()->whereNotNull('last_used_at')->count())->toBe(2);
});

it('takes either, or needs both', function (string $check, bool $place, bool $device, bool $in) {
    [, $company, , $person] = checkedCompany($check);
    $response = clockWith($company, $person, $place ? TAHRIR : GIZA, $device ? officeDevice($company) : null);

    $in ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('attendance');
})->with([
    ['either', true, false, true], ['either', false, true, true], ['either', false, false, false],
    ['both', true, true, true], ['both', true, false, false], ['both', false, true, false],
]);

it('lets anyone leave, and shows who left from elsewhere', function () {
    [, $company, , $person] = checkedCompany('location');
    clockWith($company, $person, TAHRIR);
    $this->travel(2)->hours();
    clockWith($company, $person, TAHRIR, way: 'out')->assertSessionHasNoErrors();
    expect(lastEntry()->left_elsewhere)->toBeFalse();

    clockWith($company, $person, TAHRIR);
    $this->travel(2)->hours();
    clockWith($company, $person, GIZA, way: 'out')->assertSessionHasNoErrors();
    expect(lastEntry())->left_elsewhere->toBeTrue()->out_at->not->toBeNull();
});

it('takes a time in from anywhere on a day approved for home', function () {
    [, $company, $manager, $person] = checkedCompany('both');
    $this->actingAs($person)->post(route('erp.home.store', $company), ['starts_on' => '2027-02-07', 'ends_on' => '2027-02-08', 'reason' => 'سباك'])->assertSessionHasNoErrors();
    $request = HomeRequest::query()->withoutGlobalScopes()->firstOrFail();
    Notification::assertSentTo($manager, PeopleRequestSent::class, fn (PeopleRequestSent $n) => $n->kind === 'home' && ! str_contains((string) $n->toMail($manager)->render(), 'سباك'));

    // Asked for isn't approved, and nobody approves their own.
    clockWith($company, $person)->assertSessionHasErrors('attendance');
    $this->post(route('erp.home.approve', [$company, $request]))->assertForbidden();
    $this->actingAs($manager)->post(route('erp.home.approve', [$company, $request]))->assertSessionHasNoErrors();
    Notification::assertSentTo($person, PeopleRequestReviewed::class, fn (PeopleRequestReviewed $n) => $n->outcome === 'approved' && str_contains((string) $n->toMail($person)->render(), '2027-02-08'));
    expect(AuditLog::query()->latest('id')->value('action'))->toBe('erp.home_approved');

    $this->actingAs($person)->get(route('erp.me', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('mine.attendance.check.home', true)->where('mine.attendance.today.home', true));
    clockWith($company, $person)->assertSessionHasNoErrors();
    expect(lastEntry())->came_from->toBe('home')->work_place_id->toBeNull();
    clockWith($company, $person, way: 'out');
    expect(lastEntry()->left_elsewhere)->toBeFalse();
    $this->get(route('erp.attendance.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('sheet.totals.home', 1));

    // Coming in anyway counts as being there.
    clockWith($company, $person, TAHRIR, officeDevice($company))->assertSessionHasNoErrors();
    expect(lastEntry()->came_from)->toBe('office');

    $this->travelTo(CarbonImmutable::parse('2027-02-09 09:00', 'Africa/Cairo'));
    clockWith($company, $person)->assertSessionHasErrors('attendance');
});

it('works from home on the same days every week until it’s ended', function () {
    [$owner, $company, $manager, $person] = checkedCompany('location');
    // Every Monday and Wednesday, until further notice, written by the manager.
    $this->actingAs($manager)->post(route('erp.home.store', $company), ['user_id' => $person->id, 'starts_on' => '2027-02-07', 'weekdays' => [3, 1]])->assertSessionHasNoErrors();
    $request = HomeRequest::query()->withoutGlobalScopes()->firstOrFail();
    expect($request)->status->value->toBe('approved')->weekdays->toBe([1, 3])->ends_on->toBeNull();
    $this->post(route('erp.home.store', $company), ['user_id' => $owner->id, 'starts_on' => '2027-02-07'])->assertSessionHasErrors('user_id');

    clockWith($company, $person)->assertSessionHasErrors('attendance');
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', 'Africa/Cairo'));
    clockWith($company, $person)->assertSessionHasNoErrors();
    clockWith($company, $person, way: 'out');

    $ask = fn (array $data) => $this->actingAs($person)->post(route('erp.home.store', $company), $data);
    $ask(['starts_on' => '2027-02-28'])->assertSessionHasErrors('starts_on');
    // A Wednesday is taken; the Tuesday before it is free.
    $ask(['starts_on' => '2027-03-02', 'ends_on' => '2027-03-04'])->assertSessionHasErrors('starts_on');
    $ask(['starts_on' => '2027-03-02', 'ends_on' => '2027-03-02', 'weekdays' => [5]])->assertSessionHasErrors('weekdays');
    $ask(['starts_on' => '2027-03-02', 'ends_on' => '2027-03-02'])->assertSessionHasNoErrors();

    $this->post(route('erp.home.cancel', [$company, $request]))->assertSessionHasNoErrors();
    clockWith($company, $person)->assertSessionHasErrors('attendance');
    $this->post(route('erp.home.cancel', [$company, $request]))->assertSessionHasErrors('home');
});

it('shows a manager the requests of their people only', function () {
    [$owner, $company, $manager, $person] = checkedCompany('none');
    [$peer] = memberOf($company, CompanyRole::Member);

    foreach ([$person, $peer] as $one) {
        $this->actingAs($one)->post(route('erp.home.store', $company), ['starts_on' => '2027-02-10', 'ends_on' => '2027-02-10']);
    }

    $theirs = HomeRequest::query()->withoutGlobalScopes()->where('user_id', $peer->id)->firstOrFail();
    $this->actingAs($manager)->get(route('erp.home.index', $company))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('erp/home')->where('view', 'review')->where('waiting', 1)->has('requests.data', 1)->where('requests.data.0.user.id', $person->id)->where('requests.data.0.can.review', true));
    $this->post(route('erp.home.reject', [$company, $theirs]), ['note' => 'لا'])->assertForbidden();
    $this->post(route('erp.home.cancel', [$company, $theirs]))->assertForbidden();
    $this->actingAs($owner)->post(route('erp.home.reject', [$company, $theirs]))->assertSessionHasErrors('note');
    $this->post(route('erp.home.reject', [$company, $theirs]), ['note' => 'عندنا اجتماع'])->assertSessionHasNoErrors();
    Notification::assertSentTo($peer, PeopleRequestReviewed::class, fn (PeopleRequestReviewed $n) => $n->outcome === 'rejected' && $n->note === 'عندنا اجتماع');
    $this->actingAs($peer)->get(route('erp.home.index', [$company, 'view' => 'all']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('view', 'mine')->where('requests.data.0.review_note', 'عندنا اجتماع'));
});

it('registers a device for everyone at once, and someone’s own once approved', function () {
    [$owner, $company, $manager, $person] = checkedCompany('either');
    $this->actingAs($person)->post(route('erp.attendance.devices.store', $company), ['name' => 'Desk', 'for_everyone' => true])->assertForbidden();
    $cookie = $this->post(route('erp.attendance.devices.store', $company), ['name' => 'Desk'])->assertSessionHasNoErrors()->getCookie(DeviceToken::COOKIE)?->getValue();
    $device = AttendanceDevice::query()->withoutGlobalScopes()->firstOrFail();
    expect($device)->approved_at->toBeNull()->user_id->toBe($person->id)->token_hash->toBe(DeviceToken::hash((string) $cookie));
    // Whoever runs attendance hears, not the manager.
    Notification::assertSentTo($owner, PeopleRequestSent::class);
    Notification::assertNotSentTo($manager, PeopleRequestSent::class);
    // Asking again on the same device asks nothing new.
    $this->withCookie(DeviceToken::COOKIE, (string) $cookie)->post(route('erp.attendance.devices.store', $company), ['name' => 'Desk']);
    expect(AttendanceDevice::query()->withoutGlobalScopes()->count())->toBe(1);

    clockWith($company, $person, null, $cookie)->assertSessionHasErrors('attendance');
    $this->actingAs($manager)->post(route('erp.attendance.devices.approve', [$company, $device]))->assertForbidden();
    $this->actingAs($owner)->post(route('erp.attendance.devices.approve', [$company, $device]))->assertSessionHasNoErrors();
    Notification::assertSentTo($person, PeopleRequestReviewed::class, fn (PeopleRequestReviewed $n) => $n->kind === 'device' && $n->outcome === 'approved');
    clockWith($company, $person, null, $cookie)->assertSessionHasNoErrors();

    $this->actingAs($owner)->withCookie(DeviceToken::COOKIE, '')->post(route('erp.attendance.devices.store', $company), ['name' => 'Reception', 'for_everyone' => true])->assertSessionHasNoErrors();
    expect(AttendanceDevice::query()->withoutGlobalScopes()->latest('id')->firstOrFail())->user_id->toBeNull()->approved_at->not->toBeNull();
    $this->get(route('erp.attendance.setup', $company))->assertInertia(fn (AssertableInertia $page) => $page->component('erp/attendance-setup')->has('devices', 2)->missing('devices.0.token_hash')->has('places', 1)->where('settings.check', 'either'));
});

it('never lets the check lock everyone out', function () {
    [$owner, $company, , $person] = checkedCompany('location');
    $place = WorkPlace::query()->withoutGlobalScopes()->firstOrFail();
    $save = fn (string $check, bool $on = true) => $this->put(route('erp.attendance.settings', $company), ['enabled' => $on, 'late_grace_minutes' => 15, 'check' => $check]);

    $this->actingAs($person)->get(route('erp.attendance.setup', $company))->assertForbidden();
    $this->post(route('erp.attendance.places.store', $company), ['name' => 'x', 'latitude' => 1, 'longitude' => 1, 'radius' => 100])->assertForbidden();
    $this->actingAs($owner)->delete(route('erp.attendance.places.destroy', [$company, $place]))->assertSessionHasErrors('attendance');
    $save('device')->assertSessionHasErrors('check');
    $save('both')->assertSessionHasErrors('check');
    $save('nowhere')->assertSessionHasErrors('check');
    $save('either')->assertSessionHasNoErrors();
    $this->put(route('erp.attendance.places.update', [$company, $place]), ['name' => 'الفرع', 'latitude' => 30.1, 'longitude' => 31.1, 'radius' => 10])->assertSessionHasErrors('radius');
    $this->put(route('erp.attendance.places.update', [$company, $place]), ['name' => 'الفرع', 'latitude' => 30.1, 'longitude' => 31.1, 'radius' => 200])->assertSessionHasNoErrors();
    $save('none')->assertSessionHasNoErrors();
    $this->delete(route('erp.attendance.places.destroy', [$company, $place]))->assertSessionHasNoErrors();
});

it('does the same for the phone app, with its token in a header', function () {
    [$owner, $company, , $person] = checkedCompany('both');
    $headers = companyHeaders($company);
    $this->actingAs($person, 'sanctum');

    $this->postJson('/api/v1/erp/attendance/in', ['location' => TAHRIR], $headers)->assertUnprocessable()->assertJsonValidationErrors('attendance');
    $token = $this->postJson('/api/v1/erp/attendance/devices', ['name' => 'Y7 Prime'], $headers)->assertCreated()->assertJsonPath('data.approved', false)->json('data.token');
    $phone = [...$headers, DeviceToken::HEADER => $token];
    $this->getJson('/api/v1/erp/me', $phone)->assertJsonPath('data.attendance.check', ['mode' => 'both', 'uses_location' => true, 'uses_device' => true, 'asks_location' => true, 'device' => 'waiting', 'home' => false, 'uses_network' => false, 'on_network' => true]);

    $this->actingAs($owner, 'sanctum');
    $id = $this->getJson('/api/v1/erp/attendance/setup', $headers)->assertOk()->json('data.devices.0.id');
    $this->postJson("/api/v1/erp/attendance/devices/{$id}/approve", [], $headers)->assertJsonPath('data.approved', true);

    $this->actingAs($person, 'sanctum');
    $this->postJson('/api/v1/erp/attendance/in', [], $phone)->assertUnprocessable();
    $this->postJson('/api/v1/erp/attendance/in', ['location' => TAHRIR], $phone)->assertCreated()
        ->assertJsonPath('data.from', 'office')->assertJsonPath('data.place', 'المقر')->assertJsonPath('data.device', 'Y7 Prime');
    $this->postJson('/api/v1/erp/attendance/out', [], $phone)->assertOk()->assertJsonPath('data.left_elsewhere', true);

    $home = $this->postJson('/api/v1/erp/home', ['starts_on' => '2027-02-08', 'ends_on' => '2027-02-08'], $headers)->assertCreated()->json('data.id');
    $this->getJson('/api/v1/erp/home', $headers)->assertJsonPath('data.0.id', $home);
    $this->actingAs($owner, 'sanctum')->getJson('/api/v1/erp/home?view=review', $headers)->assertJsonPath('data.0.can.review', true);
    $this->postJson("/api/v1/erp/home/{$home}/approve", [], $headers)->assertJsonPath('data.status', 'approved');
});

/*
| The company's own internet line: on top of the place or device check,
| from the address the server sees, which a request can't make up.
*/

const OFFICE_LINE = '41.33.10.25';

function onNetwork(string $check, array $networks = ['41.33.10.0/24']): array
{
    $made = checkedCompany($check);
    inCompany($made[1], fn () => ErpSettings::query()->firstOrFail()->update(['attendance_networks' => $networks]));

    return $made;
}

function fromAddress(string $ip): void
{
    test()->withServerVariables(['REMOTE_ADDR' => $ip]);
}

it('takes a time in only from the company’s line, on top of its place', function () {
    [, $company, , $person] = onNetwork('location');

    fromAddress('197.45.1.9');
    clockWith($company, $person, TAHRIR)->assertSessionHasErrors('attendance');
    expect(session('errors')->first('attendance'))->toBe(__('erp.errors.network_outside'));

    fromAddress(OFFICE_LINE);
    clockWith($company, $person, GIZA)->assertSessionHasErrors('attendance');
    clockWith($company, $person, TAHRIR)->assertSessionHasNoErrors();
    expect(lastEntry())->came_from->toBe('office');
});

it('can check the line alone', function () {
    [, $company, , $person] = onNetwork('none', ['41.33.10.25', '2001:db8::/48']);

    fromAddress('197.45.1.9');
    clockWith($company, $person)->assertSessionHasErrors('attendance');

    fromAddress('2001:db8::7');
    clockWith($company, $person)->assertSessionHasNoErrors();
    expect(lastEntry())->came_from->toBe('office')->work_place_id->toBeNull();
});

it('does not believe an address the request names itself', function () {
    [, $company, , $person] = onNetwork('none');
    fromAddress('197.45.1.9');

    $this->actingAs($person)->withHeaders(['X-Forwarded-For' => OFFICE_LINE, 'X-Real-IP' => OFFICE_LINE, 'Client-IP' => OFFICE_LINE])
        ->post(route('erp.attendance.in', $company))->assertSessionHasErrors('attendance');
    expect(AttendanceEntry::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('lets someone approved for home clock in from anywhere', function () {
    [, $company, $manager, $person] = onNetwork('none');
    inCompany($company, fn () => HomeRequest::query()->create(['user_id' => $person->id, 'starts_on' => '2027-02-07', 'ends_on' => '2027-02-07', 'status' => 'approved', 'created_by' => $manager->id]));

    fromAddress('197.45.1.9');
    clockWith($company, $person)->assertSessionHasNoErrors();
    expect(lastEntry()->came_from)->toBe('home');
});

it('lets whoever runs attendance list the lines, and keeps them when the phone app leaves them out', function () {
    [$owner, $company, , $person] = checkedCompany('location');
    $save = fn (array $more) => $this->put(route('erp.attendance.settings', $company), ['enabled' => true, 'late_grace_minutes' => 10, 'check' => 'location', ...$more]);
    $saved = fn () => inCompany($company, fn () => ErpSettings::query()->firstOrFail()->attendance_networks);

    $this->actingAs($person);
    $save(['networks' => [OFFICE_LINE]])->assertForbidden();

    $this->actingAs($owner);
    fromAddress(OFFICE_LINE);
    $this->get(route('erp.attendance.setup', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('your_address', OFFICE_LINE)->where('settings.networks', []));

    $save(['networks' => ['not an address']])->assertSessionHasErrors('networks.0');
    $save(['networks' => ['10.0.0.0/8']])->assertSessionHasErrors('networks.0');
    $save(['networks' => [' 41.33.10.0/24 ', OFFICE_LINE]])->assertSessionHasNoErrors();
    expect($saved())->toBe(['41.33.10.0/24', OFFICE_LINE]);

    $save([])->assertSessionHasNoErrors();
    expect($saved())->toBe(['41.33.10.0/24', OFFICE_LINE]);

    $this->actingAs($owner, 'sanctum')->putJson('/api/v1/erp/attendance/setup', ['enabled' => true, 'late_grace_minutes' => 10, 'networks' => []], companyHeaders($company))->assertOk();
    expect($saved())->toBeNull();
});
