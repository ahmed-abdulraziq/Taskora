<?php

namespace App\Domain\Companies\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a company's Owners and Admins that someone with the company's
 * verified email domain asked to join (T-119).
 */
class JoinRequested extends Notification
{
    use Queueable;

    public function __construct(
        public string $name,
        public string $email,
        public string $companyName,
        public string $companySlug,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['name' => $this->name, 'email' => $this->email, 'company' => $this->companyName];

        return (new MailMessage)
            ->subject(__('companies.join.mail.requested.subject', $params))
            ->line(__('companies.join.mail.requested.body', $params))
            ->action(__('companies.join.mail.requested.action'), url($this->companySlug.'/members'));
    }
}
