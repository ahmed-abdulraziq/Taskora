<?php

namespace App\Domain\Meetings\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Meetings\Enums\SummaryStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One request for a draft of a meeting's minutes. The row stays, without
 * its text, to count the month's summaries.
 *
 * @property int $id
 * @property int $company_id
 * @property int $meeting_id
 * @property int|null $user_id
 * @property SummaryStatus $status
 * @property string|null $error
 * @property string|null $transcript
 * @property array{minutes: string, decisions: string, items: list<array{title: string, assignee_id: int|null, due_on: string|null}>}|null $draft
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property CarbonImmutable|null $created_at
 * @property-read Meeting $meeting
 * @property-read User|null $user
 */
class MeetingSummary extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'meeting_id', 'user_id', 'status', 'error', 'transcript', 'draft', 'input_tokens', 'output_tokens'];

    protected $hidden = ['transcript'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'meeting_id' => 'integer',
            'user_id' => 'integer',
            'status' => SummaryStatus::class,
            'transcript' => 'encrypted',
            'draft' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'created_at' => 'immutable_datetime',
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
