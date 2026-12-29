<?php

namespace App\Domain\Identity\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Confirms that an account will be deleted, and how to keep it (T-603).
 * Sent to the address directly: an account being deleted gets no other
 * email.
 */
class AccountDeletionScheduled extends Notification
{
    use Queueable;

    public function __construct(public CarbonInterface $deletesAt) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $date = $this->deletesAt->locale(app()->getLocale())->translatedFormat('j F Y');

        return (new MailMessage)
            ->subject(__('identity.leaving.mail.subject'))
            ->line(__('identity.leaving.mail.body', ['date' => $date]))
            ->action(__('identity.leaving.mail.keep'), route('login'))
            ->line(__('identity.leaving.mail.ignore'));
    }
}
