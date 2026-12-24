<?php

namespace App\Domain\Files\Notifications;

use App\Domain\Files\Enums\StorageProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a company's Owners and Admins that its own storage stopped taking
 * files, and why. Uploads fail until someone fixes it or goes back to the
 * platform's storage.
 */
class CompanyStorageNeedsAttention extends Notification
{
    use Queueable;

    public function __construct(public string $companyName, public string $companySlug, public StorageProvider $provider, public string $reason) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['service' => $this->provider->label(), 'company' => $this->companyName];

        return (new MailMessage)
            ->subject(__('storage.mail.subject', $params))
            ->line(__('storage.mail.body', $params))
            ->line(__('storage.problems.'.$this->reason))
            ->line(__('storage.mail.fallback'))
            ->action(__('storage.mail.open'), url($this->companySlug.'/storage'));
    }
}
