<?php

namespace App\Domain\Intake\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Models\Lead;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one person sent from a form, kept as it was, and the possible
 * client or task it became.
 *
 * @property int $id
 * @property int $company_id
 * @property int $request_form_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $organization
 * @property string $message
 * @property list<array{label: string, answer: string}> $answers
 * @property int|null $lead_id
 * @property int|null $task_id
 * @property CarbonImmutable|null $created_at
 * @property-read RequestForm $form
 * @property-read Lead|null $lead
 * @property-read Task|null $task
 */
class FormEntry extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'request_form_id', 'name', 'email', 'phone', 'organization', 'message', 'answers', 'lead_id', 'task_id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'request_form_id' => 'integer',
            'answers' => 'array',
            'lead_id' => 'integer',
            'task_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<RequestForm, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(RequestForm::class, 'request_form_id');
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
