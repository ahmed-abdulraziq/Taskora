<?php

namespace App\Domain\Erp\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone that repeating statements were written and wait for them
 * to be looked at and sent.
 */
class StatementsReady extends Notification
{
    use Queueable;

    private const LISTED = 20;

    /**
     * @param  list<array{id: int, client: string, title: string|null}>  $items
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
            ->subject(__('erp.mail.repeats.subject', ['company' => $this->companyName]))
            ->line(__('erp.mail.repeats.body'));

        foreach (array_slice($this->items, 0, self::LISTED) as $item) {
            $mail->line($item['title'] ? $item['client'].': '.$item['title'] : $item['client']);
        }

        return $mail->action(__('erp.mail.repeats.open'), count($this->items) === 1
            ? route('erp.documents.show', ['company' => $this->companySlug, 'document' => $this->items[0]['id']])
            : route('erp.statements.index', ['company' => $this->companySlug, 'status' => 'draft']));
    }
}
