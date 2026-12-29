<?php

namespace App\Domain\Erp\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone which possible clients they are to get back to today.
 */
class LeadsDue extends Notification
{
    use Queueable;

    private const LISTED = 20;

    /**
     * @param  list<array{id: int, name: string, step: string|null}>  $items
     */
    public function __construct(public array $items, public string $companySlug, public string $companyName) {}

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
            ->subject(__('erp.mail.leads.subject', ['company' => $this->companyName]))
            ->line(__('erp.mail.leads.body'));

        foreach (array_slice($this->items, 0, self::LISTED) as $item) {
            $mail->line($item['step'] ? __('erp.mail.leads.line', ['name' => $item['name'], 'step' => $item['step']]) : $item['name']);
        }

        return $mail->action(__('erp.mail.leads.open'), count($this->items) === 1
            ? route('erp.leads.show', ['company' => $this->companySlug, 'lead' => $this->items[0]['id']])
            : route('erp.leads.index', ['company' => $this->companySlug]));
    }
}
