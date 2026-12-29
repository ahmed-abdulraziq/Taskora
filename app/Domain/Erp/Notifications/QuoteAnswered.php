<?php

namespace App\Domain\Erp\Notifications;

use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Support\DocumentLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever made and sent a quote what the client answered.
 */
class QuoteAnswered extends Notification
{
    use Queueable;

    public function __construct(public ErpDocument $quote, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $answer = $this->quote->status === DocumentStatus::Accepted ? 'accepted' : 'rejected';
        $params = [
            'number' => $this->quote->number,
            'client' => $this->quote->buyer['name'] ?? '',
            'name' => $this->quote->response_name,
        ];
        $mail = (new MailMessage)
            ->subject(__("erp.mail.answered.{$answer}_subject", $params))
            ->line(__("erp.mail.answered.{$answer}", $params));

        if ($this->quote->response_note) {
            $mail->line(__('erp.mail.answered.note', ['note' => $this->quote->response_note]));
        }

        return $mail->action(__('erp.mail.answered.open'), DocumentLinks::internal($this->companySlug, $this->quote));
    }
}
