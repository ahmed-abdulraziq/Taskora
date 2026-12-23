<?php

namespace App\Domain\Reports\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A large report export is ready to download (T-507).
 */
class ReportReady extends Notification
{
    use Queueable;

    public function __construct(public string $period, public string $link) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('reports.mail.subject'))
            ->line(__('reports.mail.body', ['period' => $this->period]))
            ->action(__('reports.mail.download'), $this->link)
            ->line(__('reports.mail.expires'));
    }
}
