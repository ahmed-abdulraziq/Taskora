<?php

namespace App\Domain\Companies\Models;

use App\Domain\Assets\Models\CompanyAsset;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\Message;
use App\Domain\Clients\Models\Client;
use App\Domain\Collaboration\Models\Comment;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\AttendanceEntry;
use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\CostRate;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\PayrollRate;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Models\WorkPlace;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Handbook\Models\CompanyPage;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Performance\Models\PerformanceReview;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Domain\Requests\Models\RequestType;
use App\Domain\Requests\Models\StaffRequest;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Models\User;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * A company is a workspace: its own members, departments, projects and data,
 * fully separated from every other company.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $logo_path
 * @property string|null $domain
 * @property Carbon|null $domain_verified_at
 * @property string|null $domain_token The value of its DNS TXT record (T-119)
 * @property string|null $verified_domain The domain, once verified; unique
 * @property string $join_policy off, auto (join as Member) or request
 * @property string|null $sso_provider google or microsoft: required sign-in (T-121)
 * @property bool $two_factor_required
 * @property string|null $industry
 * @property string|null $size
 * @property string|null $country
 * @property string $timezone
 * @property string $locale
 * @property list<int>|null $work_week
 * @property int $week_starts_on 0 = Sunday ... 6 = Saturday
 * @property array<string, mixed>|null $settings
 * @property int|null $plan_limit_id
 * @property array<string, int>|null $limit_overrides
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at When an Owner deleted it; it's closed from then on
 * @property Carbon|null $purge_at When it's erased for good, unless restored first (T-603)
 * @property int|null $deleted_by
 * @property bool $deleted_with_account Deleted because its only person deleted their account
 * @property Carbon|null $suspended_at Suspended by a platform admin: nobody can open it (T-605)
 * @property string|null $suspension_reason
 * @property-read string|null $logo_url
 * @property-read Membership|null $membership The pivot, when loaded through User::companies()
 */
#[UseFactory(CompanyFactory::class)]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'logo_path', 'domain', 'industry', 'size', 'country',
        'timezone', 'locale', 'work_week', 'week_starts_on', 'settings', 'created_by',
    ];

    protected $appends = ['logo_url'];

    protected $hidden = ['domain_token'];

    protected $attributes = ['join_policy' => 'off', 'two_factor_required' => false];

    protected function casts(): array
    {
        return [
            'domain_verified_at' => 'datetime',
            'work_week' => 'array',
            'week_starts_on' => 'integer',
            'settings' => 'array',
            'limit_overrides' => 'array',
            'two_factor_required' => 'boolean',
            'purge_at' => 'datetime',
            'suspended_at' => 'datetime',
            'deleted_with_account' => 'boolean',
        ];
    }

    /**
     * The work week as whole numbers. The settings form used to save its days
     * as text, which matched no day anywhere the week is read.
     *
     * @return Attribute<list<int>|null, never>
     */
    protected function workWeek(): Attribute
    {
        return Attribute::get(function (?string $value): ?array {
            $days = $value === null ? null : json_decode($value, true);

            return is_array($days) ? array_map(intval(...), array_values($days)) : null;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /**
     * Saves an uploaded logo to the public disk and returns its path.
     */
    public function storeLogo(UploadedFile $logo): string
    {
        $path = $logo->store("companies/{$this->id}", 'public');

        if ($path === false) {
            throw ValidationException::withMessages(['logo' => __('validation.uploaded', ['attribute' => 'logo'])]);
        }

        return $path;
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Same as memberships(); named for the {member} route parameter.
     *
     * @return HasMany<Membership, $this>
     */
    public function members(): HasMany
    {
        return $this->memberships();
    }

    /**
     * @return BelongsToMany<User, $this, Membership, 'membership'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_user')
            ->using(Membership::class)
            ->as('membership')
            ->withPivot(['id', 'role', 'custom_role_id', 'status', 'job_title', 'department_id', 'manager_id', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<Department, $this>
     */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    /**
     * @return HasMany<Team, $this>
     */
    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /**
     * @return HasMany<Client, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * Named for the {document} route parameter (ERP).
     *
     * @return HasMany<ErpDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ErpDocument::class);
    }

    /**
     * Named for the {catalogItem} route parameter (ERP).
     *
     * @return HasMany<CatalogItem, $this>
     */
    public function catalogItems(): HasMany
    {
        return $this->hasMany(CatalogItem::class);
    }

    /**
     * Named for the {billRate} route parameter (ERP).
     *
     * @return HasMany<BillRate, $this>
     */
    public function billRates(): HasMany
    {
        return $this->hasMany(BillRate::class);
    }

    /**
     * Named for the {costRate} route parameter (ERP).
     *
     * @return HasMany<CostRate, $this>
     */
    public function costRates(): HasMany
    {
        return $this->hasMany(CostRate::class);
    }

    /**
     * Named for the {expense} route parameter (ERP).
     *
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Named for the {leaveType} route parameter (ERP).
     *
     * @return HasMany<LeaveType, $this>
     */
    public function leaveTypes(): HasMany
    {
        return $this->hasMany(LeaveType::class);
    }

    /**
     * Named for the {leaveRequest} route parameter (ERP).
     *
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * Named for the {homeRequest} route parameter (ERP).
     *
     * @return HasMany<HomeRequest, $this>
     */
    public function homeRequests(): HasMany
    {
        return $this->hasMany(HomeRequest::class);
    }

    /**
     * Named for the {workPlace} route parameter (ERP).
     *
     * @return HasMany<WorkPlace, $this>
     */
    public function workPlaces(): HasMany
    {
        return $this->hasMany(WorkPlace::class);
    }

    /**
     * Named for the {attendanceDevice} route parameter (ERP).
     *
     * @return HasMany<AttendanceDevice, $this>
     */
    public function attendanceDevices(): HasMany
    {
        return $this->hasMany(AttendanceDevice::class);
    }

    /**
     * Named for the {attendanceEntry} route parameter (ERP).
     *
     * @return HasMany<AttendanceEntry, $this>
     */
    public function attendanceEntries(): HasMany
    {
        return $this->hasMany(AttendanceEntry::class);
    }

    /**
     * Named for the {advance} route parameter (ERP).
     *
     * @return HasMany<Advance, $this>
     */
    public function advances(): HasMany
    {
        return $this->hasMany(Advance::class);
    }

    /**
     * Named for the {contract} route parameter (ERP).
     *
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * Named for the {payroll} route parameter (ERP).
     *
     * @return HasMany<Payroll, $this>
     */
    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    /**
     * Named for the {payslip} route parameter (ERP).
     *
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * Named for the {settlement} route parameter (ERP).
     *
     * @return HasMany<Settlement, $this>
     */
    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class);
    }

    /**
     * Named for the {requestType} route parameter.
     *
     * @return HasMany<RequestType, $this>
     */
    public function requestTypes(): HasMany
    {
        return $this->hasMany(RequestType::class);
    }

    /**
     * Named for the {staffRequest} route parameter.
     *
     * @return HasMany<StaffRequest, $this>
     */
    public function staffRequests(): HasMany
    {
        return $this->hasMany(StaffRequest::class);
    }

    /**
     * Named for the {performanceReview} route parameter.
     *
     * @return HasMany<PerformanceReview, $this>
     */
    public function performanceReviews(): HasMany
    {
        return $this->hasMany(PerformanceReview::class);
    }

    /**
     * Named for the {companyAsset} route parameter.
     *
     * @return HasMany<CompanyAsset, $this>
     */
    public function companyAssets(): HasMany
    {
        return $this->hasMany(CompanyAsset::class);
    }

    /**
     * Named for the {companyPage} route parameter.
     *
     * @return HasMany<CompanyPage, $this>
     */
    public function companyPages(): HasMany
    {
        return $this->hasMany(CompanyPage::class);
    }

    /**
     * Named for the {jobOpening} route parameter.
     *
     * @return HasMany<JobOpening, $this>
     */
    public function jobOpenings(): HasMany
    {
        return $this->hasMany(JobOpening::class);
    }

    /**
     * Named for the {requestForm} route parameter.
     *
     * @return HasMany<RequestForm, $this>
     */
    public function requestForms(): HasMany
    {
        return $this->hasMany(RequestForm::class);
    }

    /**
     * Named for the {lead} route parameter (ERP).
     *
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /**
     * Named for the {supplier} route parameter (ERP).
     *
     * @return HasMany<Supplier, $this>
     */
    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    /**
     * Named for the {purchase} route parameter (ERP).
     *
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /**
     * Named for the {payrollRate} route parameter (ERP).
     *
     * @return HasMany<PayrollRate, $this>
     */
    public function payrollRates(): HasMany
    {
        return $this->hasMany(PayrollRate::class);
    }

    /**
     * @return HasMany<CustomRole, $this>
     */
    public function customRoles(): HasMany
    {
        return $this->hasMany(CustomRole::class);
    }

    /**
     * @return HasMany<Holiday, $this>
     */
    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }

    /**
     * @return HasMany<JoinRequest, $this>
     */
    public function joinRequests(): HasMany
    {
        return $this->hasMany(JoinRequest::class);
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Named for the {timeEntry} route parameter.
     *
     * @return HasMany<TimeEntry, $this>
     */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /**
     * @return HasMany<Timesheet, $this>
     */
    public function timesheets(): HasMany
    {
        return $this->hasMany(Timesheet::class);
    }

    /**
     * @return HasMany<Folder, $this>
     */
    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class);
    }

    /**
     * @return HasMany<File, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(File::class);
    }

    /**
     * Named for the {grant} route parameter.
     *
     * @return HasMany<AccessGrant, $this>
     */
    public function grants(): HasMany
    {
        return $this->hasMany(AccessGrant::class);
    }

    /**
     * @return HasMany<Meeting, $this>
     */
    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class);
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Named for the {accessRequest} route parameter.
     *
     * @return HasMany<AccessRequest, $this>
     */
    public function accessRequests(): HasMany
    {
        return $this->hasMany(AccessRequest::class);
    }

    /**
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * @return BelongsTo<PlanLimit, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanLimit::class, 'plan_limit_id');
    }

    public function membershipFor(User $user): ?Membership
    {
        return $this->memberships()->where('user_id', $user->id)->first();
    }

    public function activeMembershipFor(User $user): ?Membership
    {
        return $this->memberships()
            ->where('user_id', $user->id)
            ->where('status', MemberStatus::Active)
            ->first();
    }

    public function ownerCount(): int
    {
        return $this->memberships()
            ->where('role', CompanyRole::Owner)
            ->where('status', MemberStatus::Active)
            ->count();
    }

    /**
     * @return HasMany<ProjectTemplate, $this>
     */
    public function projectTemplates(): HasMany
    {
        return $this->hasMany(ProjectTemplate::class);
    }

    /**
     * The company's own online storage.
     *
     * @return HasMany<StorageConnection, $this>
     */
    public function storageConnections(): HasMany
    {
        return $this->hasMany(StorageConnection::class);
    }

    /**
     * Work posted for freelancers. Named for the {marketProject} route
     * parameter.
     *
     * @return HasMany<MarketProject, $this>
     */
    public function marketProjects(): HasMany
    {
        return $this->hasMany(MarketProject::class);
    }
}
