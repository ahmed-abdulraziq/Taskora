<?php

namespace App\Domain\Assets\Notifications;

use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone it's time to give something back.
 */
class AssetDue extends Notification
{
    use Queueable;

    public function __construct(public string $asset, public string $dueOn, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['asset' => PlainText::line($this->asset, 100), 'date' => $this->dueOn];

        return (new MailMessage)
            ->subject(__('assets.mail.due_subject', $params))
            ->line(__('assets.mail.due', $params))
            ->action(__('assets.mail.open'), route('assets.index', ['company' => $this->companySlug]));
    }
}
