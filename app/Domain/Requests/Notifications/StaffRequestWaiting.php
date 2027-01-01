<?php

namespace App\Domain\Requests\Notifications;

use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever decides that a request waits for them. What the person
 * wrote stays in the app.
 */
class StaffRequestWaiting extends Notification
{
    use Queueable;

    public function __construct(public string $request, public string $person, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['name' => PlainText::line($this->person, 60), 'request' => PlainText::line($this->request, 80)];

        return (new MailMessage)
            ->subject(__('requests.mail.waiting_subject', $params))
            ->line(__('requests.mail.waiting', $params))
            ->action(__('requests.mail.open'), route('requests.index', ['company' => $this->companySlug, 'view' => 'review']));
    }
}
