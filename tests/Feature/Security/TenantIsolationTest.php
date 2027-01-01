<?php

use App\Domain\Assets\Models\CompanyAsset;
use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Enums\RoomVisibility;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\Message;
use App\Domain\Chat\Support\ChatRooms;
use App\Domain\Clients\Models\Client;
use App\Domain\Collaboration\Models\Comment;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Holiday;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Models\JoinRequest;
use App\Domain\Companies\Models\Team;
use App\Domain\Erp\Actions\ManageErp;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\AttendanceEntry;
use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\CostRate;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\PayrollRate;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Models\WorkPlace;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\GitHub\Models\ProjectRepository;
use App\Domain\Handbook\Models\CompanyPage;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingActionItem;
use App\Domain\Performance\Models\PerformanceReview;
use App\Domain\Projects\Models\Label;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Domain\Reports\Jobs\ExportReport;
use App\Domain\Requests\Models\RequestType;
use App\Domain\Requests\Models\StaffRequest;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Http\Middleware\SetCurrentCompany;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
| H5: one test over every company route, web and API, so new features are
| covered without anyone remembering to add a test.
|
| 1. Someone outside the company gets a 404 on every route of it.
| 2. A member of another company (its Owner, so permissions can't hide a
|    leak) gets a 403 or 404 when any one id in the URL belongs to the
|    first company, with the rest of the URL valid in their own.
|
| A new route parameter fails the test until it is added to isolationFixture().
*/

/**
 * One of everything a company route can point at, keyed by the route's
 * parameter name.
 *
 * @return array<string, string|int>
 */
function isolationFixture(Company $company, User $owner, string $key): array
{
    return inCompany($company, function () use ($company, $owner, $key) {
        $other = joinCompany(User::factory()->create(), $company, CompanyRole::Member);
        $project = makeProject($company, $owner, ['key' => $key, 'name' => 'Project '.$key]);
        $task = makeTask($project, $owner);
        $blocker = makeTask($project, $owner, ['title' => 'Blocker']);
        $folder = subfolder(companyRoot($company), $owner, 'Folder '.$key);
        $file = upload($folder, $owner);
        $label = Label::query()->create(['company_id' => $company->id, 'project_id' => $project->id, 'name' => 'Bug', 'color' => 'red']);
        $team = Team::query()->create(['company_id' => $company->id, 'name' => 'Team '.$key]);
        $department = Department::query()->create(['company_id' => $company->id, 'name' => 'Dept '.$key]);
        $invitation = Invitation::query()->create([
            'company_id' => $company->id,
            'email' => Str::lower($key).'@example.com',
            'role' => CompanyRole::Member->value,
            'token_hash' => hash('sha256', Str::random(40)),
            'invited_by' => $owner->id,
            'expires_at' => now()->addDays(7),
        ]);
        $grant = AccessGrant::query()->create([
            'company_id' => $company->id,
            'subject_type' => Folder::MORPH,
            'subject_id' => $folder->id,
            'user_id' => $other->id,
            'level' => 'view',
            'allow_download' => true,
            'granted_by' => $owner->id,
        ]);
        $request = AccessRequest::query()->create([
            'company_id' => $company->id,
            'subject_type' => Folder::MORPH,
            'subject_id' => $folder->id,
            'user_id' => $other->id,
            'level' => 'edit',
            'status' => 'pending',
        ]);
        $entry = TimeEntry::query()->create([
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'project_id' => $project->id,
            'task_id' => $task->id,
            'spent_on' => now()->toDateString(),
            'duration_seconds' => 1800,
            'source' => 'manual',
        ]);
        $timesheet = Timesheet::query()->create([
            'company_id' => $company->id,
            'user_id' => $other->id,
            'week_start' => now()->startOfWeek()->toDateString(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        $meeting = Meeting::query()->forceCreate([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'organizer_id' => $owner->id,
            'title' => 'Meeting '.$key,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'provider' => 'in_person',
            'location' => 'Room 1',
            'status' => 'scheduled',
            'uid' => (string) Str::uuid(),
        ]);
        $item = MeetingActionItem::query()->create([
            'company_id' => $company->id,
            'meeting_id' => $meeting->id,
            'title' => 'Follow up',
            'created_by' => $owner->id,
        ]);
        $conversation = Conversation::query()->create([
            'type' => ConversationType::Room,
            'name' => 'Room '.$key,
            'visibility' => RoomVisibility::Private,
            'created_by' => $owner->id,
        ]);
        app(ChatRooms::class)->join($conversation, $owner->id);
        app(ChatRooms::class)->join($conversation, $other->id);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'user_id' => $owner->id,
            'body' => 'Hello '.$key,
        ]);

        $comment = Comment::query()->create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'task_id' => $task->id,
            'user_id' => $owner->id,
            'body' => 'Comment '.$key,
        ]);
        $milestone = Milestone::query()->create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'name' => 'Beta '.$key,
            'due_on' => '2027-01-15',
        ]);
        $sprint = Sprint::query()->create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'name' => 'Sprint '.$key,
            'starts_on' => '2027-01-04',
            'ends_on' => '2027-01-15',
        ]);
        $repository = ProjectRepository::query()->create(['company_id' => $company->id, 'project_id' => $project->id, 'repository' => 'acme/website', 'repository_key' => 'acme/website']);
        $client = Client::query()->create(['company_id' => $company->id, 'name' => 'Client '.$key]);
        $joinRequest = JoinRequest::query()->create(['company_id' => $company->id, 'user_id' => $other->id]);
        $customRole = CustomRole::query()->create(['company_id' => $company->id, 'name' => 'Role '.$key, 'permissions' => ['reports.view']]);
        $holiday = Holiday::query()->create(['company_id' => $company->id, 'name' => 'Holiday '.$key, 'starts_on' => '2026-10-06', 'ends_on' => '2026-10-06']);
        $notification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'task.assigned',
            'notifiable_type' => $owner->getMorphClass(),
            'notifiable_id' => $owner->id,
            'data' => ['company_id' => $company->id, 'task_id' => $task->id, 'project_key' => $key, 'number' => $task->number, 'title' => $task->title],
        ]);

        // The ERP is on, so its routes answer for themselves and not only
        // because the section is off.
        app(ManageErp::class)->enable($company, $owner);
        $erpDocument = ErpDocument::query()->create(['type' => 'statement', 'status' => 'draft', 'client_id' => $client->id, 'currency' => 'SAR']);
        $erpPayment = $erpDocument->payments()->create(['company_id' => $company->id, 'amount' => '10', 'paid_on' => '2027-01-05', 'method' => 'cash']);
        $catalogItem = CatalogItem::query()->create(['kind' => 'service', 'name' => 'Item '.$key, 'price' => '10']);
        $billRate = BillRate::query()->create(['client_id' => $client->id, 'hourly_rate' => '100']);
        $costRate = CostRate::query()->create(['user_id' => $owner->id, 'hourly_cost' => '50', 'effective_from' => '2027-01-01']);
        $expense = Expense::query()->create(['user_id' => $owner->id, 'category' => 'other', 'currency' => 'SAR', 'amount' => '10', 'spent_on' => '2027-01-05', 'status' => 'submitted']);

        $leaveType = LeaveType::query()->create(['name' => 'Leave '.$key]);
        $leaveRequest = LeaveRequest::query()->create(['user_id' => $owner->id, 'leave_type_id' => $leaveType->id, 'starts_on' => '2027-01-05', 'ends_on' => '2027-01-05', 'part' => 'full', 'halves' => 2, 'status' => 'submitted']);
        $attendanceEntry = AttendanceEntry::query()->create(['user_id' => $owner->id, 'day' => '2027-01-05', 'in_at' => '2027-01-05 08:00', 'out_at' => '2027-01-05 16:00']);
        $advance = Advance::query()->create(['user_id' => $owner->id, 'currency' => 'SAR', 'amount' => '10', 'installments' => 1, 'first_due_on' => '2027-02-01', 'status' => 'paid']);
        $repayment = $advance->repayments()->create(['company_id' => $company->id, 'amount' => '5', 'repaid_on' => '2027-02-01', 'method' => 'cash']);

        $contract = Contract::query()->create(['user_id' => $owner->id, 'person_name' => $owner->name, 'kind' => 'open', 'starts_on' => '2027-01-01', 'currency' => 'SAR', 'basic' => '1000']);
        $payroll = Payroll::query()->create(['month' => '2027-01-01', 'status' => 'draft', 'currency' => 'SAR']);
        $payslip = $payroll->payslips()->create(['company_id' => $company->id, 'user_id' => $owner->id, 'person_name' => $owner->name]);
        $payslipLine = $payslip->lines()->create(['company_id' => $company->id, 'kind' => 'addition', 'label' => 'Bonus', 'amount' => '10']);
        $settlement = Settlement::query()->create(['contract_id' => $contract->id, 'user_id' => $owner->id, 'person_name' => $owner->name, 'status' => 'draft', 'currency' => 'SAR', 'reason' => 'ended', 'service_from' => '2027-01-01', 'left_on' => '2027-02-01']);
        $payrollRate = PayrollRate::query()->create(['scheme' => 'sa_foreign', 'effective_from' => '2030-01-01', 'data' => ['employee' => '0', 'employer' => '2']]);

        ErpSettings::query()->where('company_id', $company->id)->update(['uses_stock' => true]);
        $requestForm = RequestForm::query()->create(['name' => 'Form '.$key, 'token' => Str::random(20), 'target' => 'lead', 'asks' => ['email' => 'required', 'phone' => 'hidden', 'organization' => 'hidden'], 'questions' => []]);
        $taskField = $project->taskFields()->create(['company_id' => $company->id, 'name' => 'Field', 'kind' => 'text', 'options' => []]);
        $requestType = RequestType::query()->create(['name' => 'Type '.$key, 'approval' => 'person', 'questions' => []]);
        $staffRequest = StaffRequest::query()->create(['request_type_id' => $requestType->id, 'user_id' => $owner->id, 'name' => 'Type', 'answers' => [], 'status' => 'pending', 'stage' => 'person', 'approval' => 'person', 'decisions' => []]);
        $companyAsset = CompanyAsset::query()->create(['name' => 'Laptop '.$key]);
        $performanceReview = PerformanceReview::query()->create(['user_id' => $owner->id, 'reviewer_name' => 'Manager '.$key, 'from_month' => now()->startOfYear(), 'to_month' => now()->startOfMonth(), 'shared_at' => now()]);
        $companyAsset->custodies()->create(['company_id' => $company->id, 'user_id' => $owner->id, 'person_name' => 'Owner', 'given_on' => now()->toDateString()]);
        $companyPage = CompanyPage::query()->create(['kind' => 'handbook', 'title' => 'Page '.$key, 'body' => 'Text', 'published_at' => now()]);
        $jobOpening = JobOpening::query()->create(['title' => 'Job '.$key, 'description' => 'Work', 'kind' => 'full_time', 'place' => 'office', 'questions' => []]);
        $application = $jobOpening->applications()->create(['company_id' => $company->id, 'name' => 'Applicant', 'email' => 'applicant@example.test', 'phone' => '0100', 'answers' => [], 'stage' => 'new', 'cv_disk' => 'local', 'cv_path' => 'cv.pdf', 'cv_name' => 'cv.pdf', 'cv_size' => 1]);
        $marketProject = MarketProject::query()->create([
            'title' => 'Work '.$key, 'description' => 'Work', 'specialty' => 'design', 'skills' => [], 'budget_min' => 100, 'budget_max' => 200,
            'currency' => 'SAR', 'days' => 5, 'closes_on' => now()->addWeek()->toDateString(), 'status' => 'open',
        ]);
        $marketOffer = $marketProject->offers()->create(['company_id' => $company->id, 'user_id' => User::factory()->create()->id, 'amount' => 100, 'days' => 5, 'message' => 'Hello', 'status' => 'sent']);
        $marketFile = $marketOffer->messages()->create(['company_id' => $company->id, 'side' => 'freelancer', 'body' => 'Hi', 'file_disk' => 'local', 'file_path' => 'a.pdf', 'file_name' => 'a.pdf', 'file_size' => 1]);
        $formEntry = $requestForm->entries()->create(['company_id' => $company->id, 'name' => 'Visitor', 'message' => 'Hello', 'answers' => []]);
        $supplier = Supplier::query()->create(['name' => 'Supplier '.$key]);
        $purchase = Purchase::query()->create(['supplier_id' => $supplier->id, 'status' => 'draft', 'currency' => 'SAR']);

        $export = (string) Str::uuid();
        Storage::disk('local')->put('exports/'.$company->id.'/'.$export.'.zip', 'zip');
        $report = Str::uuid().'.pdf';
        Storage::disk('local')->put(ExportReport::path($company->id, $owner->id, $report), '%PDF-');

        return [
            'company' => $company->slug,
            'export' => $export,
            'report' => $report,
            'provider' => 'teams',
            'project' => $project->key,
            'task' => $task->id,
            'blocker' => $blocker->id,
            'status' => (int) $project->statuses()->value('id'),
            'label' => $label->id,
            'team' => $team->id,
            'department' => $department->id,
            'member' => (int) $company->memberships()->where('user_id', $other->id)->value('id'),
            'user' => $other->id,
            'invitation' => $invitation->id,
            'folder' => $folder->id,
            'file' => $file->id,
            'version' => (int) $file->versions()->value('id'),
            'type' => Folder::MORPH,
            'target' => 'tasks',
            'projectTemplate' => ProjectTemplate::query()->create(['name' => 'Template '.$key, 'content' => [], 'tasks_count' => 0])->id,
            'id' => $folder->id,
            'grant' => $grant->id,
            'accessRequest' => $request->id,
            'timeEntry' => $entry->id,
            'timesheet' => $timesheet->id,
            'meeting' => $meeting->id,
            'actionItem' => $item->id,
            'item' => $item->id,
            'conversation' => $conversation->id,
            'message' => $message->id,
            'comment' => $comment->id,
            'client' => $client->id,
            'joinRequest' => $joinRequest->id,
            'customRole' => $customRole->id,
            'holiday' => $holiday->id,
            'milestone' => $milestone->id,
            'sprint' => $sprint->id,
            'repository' => $repository->id,
            'document' => $erpDocument->id,
            'payment' => $erpPayment->id,
            'catalogItem' => $catalogItem->id,
            'billRate' => $billRate->id,
            'costRate' => $costRate->id,
            'expense' => $expense->id,
            'leaveType' => $leaveType->id,
            'leaveRequest' => $leaveRequest->id,
            'attendanceEntry' => $attendanceEntry->id,
            'workPlace' => WorkPlace::query()->create(['name' => 'Place '.$key, 'latitude' => 30, 'longitude' => 31, 'radius' => 100])->id,
            'attendanceDevice' => AttendanceDevice::query()->create(['name' => 'Device '.$key, 'token_hash' => hash('sha256', $key)])->id,
            'homeRequest' => HomeRequest::query()->create(['user_id' => $owner->id, 'starts_on' => '2027-01-05', 'status' => 'submitted'])->id,
            'advance' => $advance->id,
            'repayment' => $repayment->id,
            'contract' => $contract->id,
            'payroll' => $payroll->id,
            'payslip' => $payslip->id,
            'line' => $payslipLine->id,
            'payrollRate' => $payrollRate->id,
            'settlement' => $settlement->id,
            'lead' => Lead::query()->create(['name' => 'Lead '.$key, 'stage' => 'new'])->id,
            'supplier' => $supplier->id,
            'requestForm' => $requestForm->id,
            'jobOpening' => $jobOpening->id,
            'marketProject' => $marketProject->id,
            'offer' => $marketOffer->id,
            'kind' => 'messages',
            'upload' => $marketFile->id,
            'companyPage' => $companyPage->id,
            'performanceReview' => $performanceReview->id,
            'companyAsset' => $companyAsset->id,
            'requestType' => $requestType->id,
            'staffRequest' => $staffRequest->id,
            'taskField' => $taskField->id,
            'application' => $application->id,
            'entry' => $formEntry->id,
            'storageConnection' => StorageConnection::query()->create(['provider' => 's3', 'credentials' => ['key' => 'k', 'secret' => 's']])->id,
            'purchase' => $purchase->id,
            'notification' => (string) $notification->getKey(),
        ];
    });
}

/**
 * @return array<int, Route>
 */
function isolationRoutes(): array
{
    return collect(Router::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => in_array(SetCurrentCompany::class, $route->gatherMiddleware(), true)
            || str_contains($route->uri(), '{company}'))
        ->values()
        ->all();
}

/**
 * @param  array<string, string|int>  $values
 */
function isolationUrl(Route $route, array $values): string
{
    return '/'.preg_replace_callback('/\{(\w+)\??\}/', function (array $m) use ($values) {
        if (! array_key_exists($m[1], $values)) {
            throw new RuntimeException("Route parameter {{$m[1]}} is not in the isolation fixture: add it to isolationFixture().");
        }

        return (string) $values[$m[1]];
    }, $route->uri());
}

/**
 * @param  array<string, string|int>  $values
 */
function isolationHit(Route $route, array $values, User $as, string $companySlug): int
{
    $method = collect($route->methods())->first(fn (string $m) => $m !== 'HEAD');
    $isApi = str_starts_with($route->uri(), 'api/');
    $headers = $isApi ? companyHeaders(Company::query()->where('slug', $companySlug)->firstOrFail()) : ['Accept' => 'text/html'];

    test()->actingAs($as, $isApi ? 'sanctum' : 'web');

    return test()->call($method, isolationUrl($route, $values), [], [], [], test()->transformHeadersToServerVars($headers))->getStatusCode();
}

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    $this->withoutMiddleware(ThrottleRequests::class);
});

it('covers a good share of the app', function () {
    expect(count(isolationRoutes()))->toBeGreaterThan(100);
});

it('hides every company route from people outside the company', function () {
    [$owner, $company] = memberOf();
    $values = isolationFixture($company, $owner, 'AAA');
    $outsider = memberOf()[0];
    $leaks = [];

    foreach (isolationRoutes() as $route) {
        $status = isolationHit($route, $values, $outsider, $company->slug);

        if ($status !== 404) {
            $leaks[] = implode('|', $route->methods()).' '.$route->uri()." → {$status}";
        }
    }

    expect($leaks)->toBe([]);
});

it('refuses ids from another company in every route', function () {
    [$ownerA, $companyA] = memberOf();
    [$ownerB, $companyB] = memberOf();
    $theirs = isolationFixture($companyA, $ownerA, 'AAA');
    $mine = isolationFixture($companyB, $ownerB, 'BBB');
    $leaks = [];

    foreach (isolationRoutes() as $route) {
        $params = array_diff($route->parameterNames(), ['company']);

        foreach ($params as $param) {
            // Users, the folder-or-file switch, the online meeting service's
            // name and the kind of import or upload aren't owned by a company.
            if (in_array($param, ['user', 'type', 'provider', 'target', 'kind'], true)) {
                continue;
            }

            $values = [...$mine, $param => $theirs[$param] ?? throw new RuntimeException("Route parameter {{$param}} is not in the isolation fixture.")];
            $status = isolationHit($route, $values, $ownerB, $companyB->slug);

            if (! in_array($status, [403, 404], true)) {
                $leaks[] = implode('|', $route->methods()).' '.$route->uri()." with their {$param} → {$status}";
            }
        }
    }

    expect($leaks)->toBe([]);
});
