<?php

namespace App\Domain\Hiring\Notifications;

use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone their application arrived. It repeats nothing they
 * wrote: anyone can type someone else's address.
 */
class ApplicationReceived extends Notification
{
    use Queueable;

    public function __construct(public string $job, public string $company) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['job' => PlainText::line($this->job, 80), 'company' => PlainText::line($this->company, 80)];

        return (new MailMessage)
            ->subject(__('hiring.mail.received_subject', $params))
            ->line(__('hiring.mail.received_body', $params))
            ->line(__('hiring.mail.received_ignore'));
    }
}
