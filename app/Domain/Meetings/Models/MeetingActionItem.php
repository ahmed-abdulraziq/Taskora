<?php

namespace App\Domain\Meetings\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something to do that came out of a meeting (T-311). It turns into a
 * task in the meeting's project with one click.
 *
 * @property int $id
 * @property int $company_id
 * @property int $meeting_id
 * @property string $title
 * @property int|null $assignee_id
 * @property CarbonImmutable|null $due_on
 * @property int|null $task_id
 * @property int|null $created_by
 * @property-read Meeting $meeting
 * @property-read User|null $assignee
 * @property-read Task|null $task
 */
class MeetingActionItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'meeting_id', 'title', 'assignee_id', 'due_on', 'task_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'meeting_id' => 'integer',
            'assignee_id' => 'integer',
            'task_id' => 'integer',
            'created_by' => 'integer',
            'due_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
