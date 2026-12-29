<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\ExpenseCategory;
use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something someone paid for, with its receipt. It counts as a cost once
 * approved, and can be charged to the project's client.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $user_id
 * @property int|null $project_id
 * @property ExpenseCategory $category
 * @property string|null $vendor
 * @property string|null $description
 * @property string $currency
 * @property numeric-string $amount tax included
 * @property numeric-string $tax_amount
 * @property CarbonImmutable $spent_on
 * @property bool $billable
 * @property bool $reimbursable
 * @property ExpenseStatus $status
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_note
 * @property CarbonImmutable|null $reimbursed_at
 * @property string|null $receipt_disk
 * @property string|null $receipt_path
 * @property string|null $receipt_name
 * @property string|null $receipt_mime
 * @property int|null $receipt_size
 * @property int|null $line_id
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 * @property-read User|null $reviewer
 * @property-read Project|null $project
 * @property-read DocumentLine|null $line
 */
class Expense extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_expenses';

    protected $fillable = [
        'company_id', 'user_id', 'project_id', 'category', 'vendor', 'description', 'currency', 'amount',
        'tax_amount', 'spent_on', 'billable', 'reimbursable', 'status',
    ];

    protected $hidden = ['receipt_disk', 'receipt_path'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'project_id' => 'integer',
            'category' => ExpenseCategory::class,
            'amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'spent_on' => 'immutable_date:Y-m-d',
            'billable' => 'boolean',
            'reimbursable' => 'boolean',
            'status' => ExpenseStatus::class,
            'reviewed_by' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'reimbursed_at' => 'immutable_datetime',
            'receipt_size' => 'integer',
            'line_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<DocumentLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(DocumentLine::class, 'line_id');
    }
}
