<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Projects\Jobs\SendChannelMessage;
use App\Domain\Projects\Models\ProjectChannel;
use App\Domain\Projects\Notifications\ChannelTurnedOff;
use App\Domain\Tasks\Models\Task;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Sends task news to a project's Teams channel (T-506): queued when a
 * task is added, done or due soon, posted to the Workflows webhook, and
 * the channel turned off after three failed messages in a row.
 */
class PostToChannel
{
    /**
     * Queues a message about the task, when its project's channel wants
     * this kind. Sent once the change is saved.
     *
     * @param  'created'|'completed'|'due_soon'  $event
     */
    public function task(Task $task, string $event): void
    {
        $channel = ProjectChannel::query()->withoutGlobalScopes()
            ->where('project_id', $task->project_id)
            ->first(['id', 'events', 'disabled_at']);

        if ($channel?->sends($event)) {
            SendChannelMessage::dispatch($task->company_id, $channel->id, $task->id, $event)->afterCommit();
        }
    }

    /**
     * Posts a message now.
     *
     * @param  array<string, mixed>  $payload
     * @return string|null what went wrong ("unreachable" or the HTTP status), or null when Teams took it
     */
    public function post(ProjectChannel $channel, array $payload): ?string
    {
        try {
            $response = Http::timeout((int) config('taskora.channels.timeout', 10))
                ->withoutRedirecting()
                ->acceptJson()
                ->post($channel->webhook_url, $payload);
        } catch (ConnectionException) {
            return 'unreachable';
        }

        return $response->successful() ? null : (string) $response->status();
    }

    /**
     * Notes how a message went. The third failure in a row turns the
     * channel off and tells the company's Owners and Admins.
     */
    public function record(ProjectChannel $channel, ?string $error): void
    {
        if ($error === null) {
            $channel->forceFill(['failures' => 0, 'last_error' => null, 'last_sent_at' => now()])->save();

            return;
        }

        // Counted in the database: messages can fail side by side.
        ProjectChannel::query()->whereKey($channel->id)->increment('failures', 1, ['last_error' => $error]);
        $channel->refresh();

        if ($channel->failures < ProjectChannel::MAX_FAILURES || $channel->disabled_at !== null) {
            return;
        }

        $channel->forceFill(['disabled_at' => now()])->save();
        $project = $channel->project;
        AuditLog::record(null, 'channel.turned_off', $project, ['name' => $project->name]);

        $company = Company::query()->findOrFail($channel->company_id);
        $settings = route('projects.settings', ['company' => $company->slug, 'project' => $project->key]);

        Membership::query()
            ->with('user')
            ->where('company_id', $company->id)
            ->where('status', MemberStatus::Active)
            ->whereIn('role', [CompanyRole::Owner->value, CompanyRole::Admin->value])
            ->get()
            ->each(fn (Membership $m) => $m->user->notify(
                (new ChannelTurnedOff($project->name, $company->name, $settings))->locale($m->user->locale ?? $company->locale),
            ));
    }
}
