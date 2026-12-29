<?php

namespace App\Domain\Companies\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone that their request to join a company was approved (T-119).
 */
class JoinApproved extends Notification
{
    use Queueable;

    public function __construct(public string $companyName, public string $companySlug) {}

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
            ->subject(__('companies.join.mail.approved.subject', $params))
            ->line(__('companies.join.mail.approved.body', $params))
            ->action(__('companies.join.mail.approved.action'), url($this->companySlug.'/dashboard'));
    }
}
