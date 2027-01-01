<?php

namespace App\Domain\Projects\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a project's leads that 80% of its budget is spent, or all of it.
 */
class BudgetNearlySpent extends Notification
{
    use Queueable;

    /**
     * @param  array{key: string, name: string}  $project
     */
    public function __construct(public array $project, public int $percent, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $kind = $this->percent >= 100 ? 'over' : 'near';
        $params = ['project' => $this->project['name'], 'percent' => $this->percent];

        return (new MailMessage)
            ->subject(__("projects.budget.mail.{$kind}_subject", $params))
            ->line(__("projects.budget.mail.{$kind}", $params))
            ->action(__('projects.budget.mail.open'), route('projects.show', ['company' => $this->companySlug, 'project' => $this->project['key']]));
    }
}
