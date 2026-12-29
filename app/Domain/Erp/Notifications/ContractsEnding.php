<?php

namespace App\Domain\Erp\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever runs contracts what runs out soon: contracts, trial
 * periods, and IDs or residence permits.
 */
class ContractsEnding extends Notification
{
    use Queueable;

    /**
     * @param  list<array{kind: string, name: string, date: string}>  $items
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
            ->subject(__('erp.mail.contracts.subject', ['company' => $this->companyName]))
            ->line(__('erp.mail.contracts.body'));

        foreach ($this->items as $item) {
            $mail->line(__('erp.mail.contracts.'.$item['kind'], ['name' => $item['name'], 'date' => $item['date']]));
        }

        return $mail->action(__('erp.mail.contracts.open'), route('erp.contracts.index', ['company' => $this->companySlug]));
    }
}
