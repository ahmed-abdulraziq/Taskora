<?php

namespace App\Domain\Erp\Notifications;

use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Support\Money;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sends a client the link to a quote or a statement of dues. Replies go
 * to the person who sent it.
 */
class DocumentForClient extends Notification implements ShouldQueue
{
    use Queueable;

    public string $number;

    public string $kind;

    public string $amount;

    public string $due;

    public string $replyTo;

    public function __construct(ErpDocument $document, public string $companyName, User $sender, public string $link)
    {
        // Plain values: a queued job has no company to read the row in.
        $this->number = (string) $document->number;
        $this->kind = $document->type->value;
        $this->amount = Money::format($document->total, $document->currency);
        $this->due = (string) $document->due_on?->toDateString();
        $this->replyTo = $sender->email;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['company' => $this->companyName, 'number' => $this->number, 'amount' => $this->amount, 'date' => $this->due];

        return (new MailMessage)
            ->replyTo($this->replyTo)
            ->subject(__("erp.mail.{$this->kind}.subject", $params))
            ->line(__("erp.mail.{$this->kind}.body", $params))
            ->line(__("erp.mail.{$this->kind}.due", $params))
            ->action(__("erp.mail.{$this->kind}.open"), $this->link);
    }
}
