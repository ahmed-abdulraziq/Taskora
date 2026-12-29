<?php

namespace App\Domain\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Someone's personal data export is ready to download (T-603).
 */
class AccountExportReady extends Notification
{
    use Queueable;

    public function __construct(public string $link) {}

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
            ->subject(__('identity.export.mail.subject'))
            ->line(__('identity.export.mail.body'))
            ->action(__('identity.export.mail.download'), $this->link)
            ->line(__('identity.export.mail.expires', ['hours' => (int) config('taskora.deletion.export_link_hours', 48)]));
    }
}
