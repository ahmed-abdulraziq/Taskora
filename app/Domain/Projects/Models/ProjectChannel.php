<?php

namespace App\Domain\Projects\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A project's Microsoft Teams channel (T-506): messages go to a Workflows
 * webhook when a task is added, is done or is due soon. After three
 * failed messages in a row it turns itself off and the company's Owners
 * and Admins are told.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property string $webhook_url
 * @property list<string> $events
 * @property int $failures
 * @property string|null $last_error
 * @property Carbon|null $last_sent_at
 * @property Carbon|null $disabled_at
 * @property int|null $created_by
 * @property-read Project $project
 */
class ProjectChannel extends Model
{
    use BelongsToCompany;

    public const EVENTS = ['created', 'completed', 'due_soon'];

    /** Failed messages in a row before the channel turns itself off. */
    public const MAX_FAILURES = 3;

    protected $fillable = ['company_id', 'project_id', 'webhook_url', 'events', 'failures', 'last_error', 'last_sent_at', 'disabled_at', 'created_by'];

    /** The address lets anyone post to the channel: it never leaves the server. */
    protected $hidden = ['webhook_url'];

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function sends(string $event): bool
    {
        return $this->disabled_at === null && in_array($event, $this->events, true);
    }

    /**
     * The address's host, which is all the settings page shows of it.
     */
    public function host(): string
    {
        return (string) parse_url($this->webhook_url, PHP_URL_HOST);
    }

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'webhook_url' => 'encrypted',
            'events' => 'array',
            'failures' => 'integer',
            'last_sent_at' => 'datetime',
            'disabled_at' => 'datetime',
            'created_by' => 'integer',
        ];
    }
}
