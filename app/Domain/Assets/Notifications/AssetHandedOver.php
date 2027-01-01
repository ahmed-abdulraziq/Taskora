<?php

namespace App\Domain\Assets\Notifications;

use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone that something of the company's is with them now, and
 * asks them to confirm it.
 */
class AssetHandedOver extends Notification
{
    use Queueable;

    public function __construct(public string $asset, public ?string $dueOn, public string $company, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['asset' => PlainText::line($this->asset, 100), 'company' => PlainText::line($this->company, 80), 'date' => (string) $this->dueOn];
        $mail = (new MailMessage)->subject(__('assets.mail.given_subject', $params))->line(__('assets.mail.given', $params));

        if ($this->dueOn) {
            $mail->line(__('assets.mail.given_due', $params));
        }

        return $mail->action(__('assets.mail.open'), route('assets.index', ['company' => $this->companySlug]));
    }
}
