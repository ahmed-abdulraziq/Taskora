<?php

namespace App\Domain\Projects\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * The Adaptive Card a project's Teams channel gets (T-506), in the
 * company's language, with a link to the task. Workflows' "Post to a
 * channel when a webhook request is received" takes it as a message with
 * one attachment.
 */
class TeamsCard
{
    /**
     * @param  'created'|'completed'|'due_soon'  $event
     * @return array<string, mixed>
     */
    public function forTask(Company $company, Project $project, Task $task, string $event): array
    {
        $locale = $this->locale($company);
        $t = fn (string $key) => $this->text('projects.channel.card.'.$key, [], $locale);
        $assignees = $task->assignees->map(fn (User $user) => $user->name)->implode('، ');

        $facts = array_values(array_filter([
            ['title' => $t('project'), 'value' => $project->name],
            $task->status ? ['title' => $t('status'), 'value' => $task->status->name] : null,
            $assignees !== '' ? ['title' => $t('assignees'), 'value' => $locale === 'ar' ? $assignees : str_replace('، ', ', ', $assignees)] : null,
            $task->due_on ? ['title' => $t('due'), 'value' => $this->day($task->due_on, $locale)] : null,
        ]));

        return $this->message($locale, [
            ['type' => 'TextBlock', 'text' => $t('headings.'.$event), 'weight' => 'Bolder', 'size' => 'Medium', 'wrap' => true],
            ['type' => 'TextBlock', 'text' => $task->ref.' · '.$task->title, 'wrap' => true],
            ['type' => 'FactSet', 'facts' => $facts],
        ], [
            ['type' => 'Action.OpenUrl', 'title' => $t('open'), 'url' => route('projects.show', ['company' => $company->slug, 'project' => $project->key, 'task' => $task->ref])],
        ]);
    }

    /**
     * The message the settings page sends to try the address.
     *
     * @return array<string, mixed>
     */
    public function test(Company $company, Project $project): array
    {
        $locale = $this->locale($company);

        return $this->message($locale, [
            ['type' => 'TextBlock', 'text' => $this->text('projects.channel.card.test', ['project' => $project->name], $locale), 'wrap' => true],
        ], [
            ['type' => 'Action.OpenUrl', 'title' => $this->text('projects.channel.card.open_project', [], $locale), 'url' => route('projects.show', ['company' => $company->slug, 'project' => $project->key])],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $body
     * @param  list<array<string, mixed>>  $actions
     * @return array<string, mixed>
     */
    private function message(string $locale, array $body, array $actions): array
    {
        return [
            'type' => 'message',
            'attachments' => [[
                'contentType' => 'application/vnd.microsoft.card.adaptive',
                'contentUrl' => null,
                'content' => [
                    '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
                    'type' => 'AdaptiveCard',
                    'version' => '1.5',
                    'rtl' => $locale === 'ar',
                    'body' => $body,
                    'actions' => $actions,
                ],
            ]],
        ];
    }

    private function locale(Company $company): string
    {
        return $company->locale ?: (string) config('app.locale');
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function text(string $key, array $replace, string $locale): string
    {
        $text = __($key, $replace, $locale);

        return is_string($text) ? $text : $key;
    }

    private function day(CarbonInterface $day, string $locale): string
    {
        return $day->locale($locale)->translatedFormat('l j F Y');
    }
}
