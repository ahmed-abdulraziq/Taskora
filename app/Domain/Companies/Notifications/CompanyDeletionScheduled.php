<?php

namespace App\Domain\Companies\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a company's Owners it was deleted, when it's erased, and how to
 * restore it until then (T-603).
 */
class CompanyDeletionScheduled extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $companyName, public string $by, public CarbonInterface $purgeAt) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = [
            'company' => $this->companyName,
            'by' => $this->by,
            'date' => $this->purgeAt->locale(app()->getLocale())->translatedFormat('j F Y'),
        ];

        return (new MailMessage)
            ->subject(__('companies.delete.mail.subject', $params))
            ->line(__('companies.delete.mail.body', $params))
            ->action(__('companies.delete.mail.restore'), route('companies.deleted'))
            ->line(__('companies.delete.mail.after', $params));
    }
}
