<?php

namespace App\Domain\Requests\Notifications;

use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone what became of what they asked for.
 */
class StaffRequestDecided extends Notification
{
    use Queueable;

    public function __construct(public string $request, public bool $approved, public ?string $note, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = $this->approved ? 'approved' : 'rejected';
        $params = ['request' => PlainText::line($this->request, 80)];
        $mail = (new MailMessage)->subject(__("requests.mail.{$key}_subject", $params))->line(__("requests.mail.{$key}", $params));

        if ($this->note) {
            $mail->line(__('requests.mail.note', ['note' => PlainText::line($this->note, 500)]));
        }

        return $mail->action(__('requests.mail.open'), route('requests.index', ['company' => $this->companySlug]));
    }
}
