<?php

namespace App\Domain\Projects\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a company's Owners and Admins that a project's Teams channel
 * turned itself off after three failed messages (T-506).
 */
class ChannelTurnedOff extends Notification
{
    use Queueable;

    public function __construct(public string $project, public string $company, public string $settingsUrl) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['project' => $this->project, 'company' => $this->company];

        return (new MailMessage)
            ->subject(__('projects.channel.mail.subject', $params))
            ->line(__('projects.channel.mail.body', $params))
            ->action(__('projects.channel.mail.action'), $this->settingsUrl);
    }
}
