<?php

namespace App\Domain\Erp\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever decides that someone asked for leave, days from home,
 * a device to clock in on or an advance. The reason they wrote stays in the app.
 */
class PeopleRequestSent extends Notification
{
    use Queueable;

    /**
     * @param  'leave'|'home'|'device'|'advance'  $kind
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
            ->action(__("erp.mail.{$this->kind}.open"), $this->url());
    }

    private function url(): string
    {
        return match ($this->kind) {
            'leave' => route('erp.leave.index', ['company' => $this->companySlug, 'view' => 'review']),
            'home' => route('erp.home.index', ['company' => $this->companySlug, 'view' => 'review']),
            'device' => route('erp.attendance.setup', ['company' => $this->companySlug]),
            'advance' => route('erp.advances.index', ['company' => $this->companySlug, 'view' => 'review']),
        };
    }
}
