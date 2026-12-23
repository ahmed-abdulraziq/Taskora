<?php

namespace App\Domain\Erp\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminds a client of the statements they are late to pay, all in one
 * email, with a link to each.
 */
class ClientOwes extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{number: string, amount: string, due: string, link: string}>  $statements
     */
    public function __construct(public string $companyName, public array $statements, public string $total, public ?string $replyTo) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['company' => $this->companyName, 'total' => $this->total];
        $mail = (new MailMessage)
            ->subject(__('erp.mail.owes.subject', $params))
            ->line(__('erp.mail.owes.body', $params));

        if ($this->replyTo !== null) {
            $mail->replyTo($this->replyTo);
        }

        foreach ($this->statements as $statement) {
            $mail->line('['.__('erp.mail.owes.line', $statement).']('.$statement['link'].')');
        }

        return $mail->line(__('erp.mail.owes.paid'));
    }
}
