<?php

namespace App\Domain\Erp\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone what became of their leave or advance, with the
 * reviewer's note when there is one.
 */
class PeopleRequestReviewed extends Notification
{
    use Queueable;

    /**
     * @param  'leave'|'advance'  $kind
     * @param  string  $outcome  approved, rejected, cancelled or paid
     * @param  array<string, string>  $params
     */
    public function __construct(public string $kind, public string $outcome, public array $params, public ?string $note, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__("erp.mail.{$this->kind}.{$this->outcome}_subject", $this->params))
            ->line(__("erp.mail.{$this->kind}.{$this->outcome}", $this->params));

        if ($this->note) {
            $mail->line(__('erp.mail.note', ['note' => $this->note]));
        }

        return $mail->action(__("erp.mail.{$this->kind}.open"), route($this->kind === 'leave' ? 'erp.leave.index' : 'erp.advances.index', ['company' => $this->companySlug, 'view' => 'mine']));
    }
}
