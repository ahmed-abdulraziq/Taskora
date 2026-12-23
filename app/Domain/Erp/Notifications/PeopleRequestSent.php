<?php

namespace App\Domain\Erp\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever decides that someone asked for leave or an advance. The
 * reason they wrote stays in the app.
 */
class PeopleRequestSent extends Notification
{
    use Queueable;

    /**
     * @param  'leave'|'advance'  $kind
     * @param  array<string, string>  $params
     */
    public function __construct(public string $kind, public array $params, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__("erp.mail.{$this->kind}.sent_subject", $this->params))
            ->line(__("erp.mail.{$this->kind}.sent", $this->params))
            ->action(__("erp.mail.{$this->kind}.open"), route($this->kind === 'leave' ? 'erp.leave.index' : 'erp.advances.index', ['company' => $this->companySlug, 'view' => 'review']));
    }
}
