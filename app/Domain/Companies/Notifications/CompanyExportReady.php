<?php

namespace App\Domain\Companies\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The company's data export is ready to download (H16).
 */
class CompanyExportReady extends Notification
{
    use Queueable;

    public function __construct(public string $companyName, public string $link) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['company' => $this->companyName];

        return (new MailMessage)
            ->subject(__('companies.export.mail.subject', $params))
            ->line(__('companies.export.mail.body', $params))
            ->action(__('companies.export.mail.download'), $this->link)
            ->line(__('companies.export.mail.expires'));
    }
}
