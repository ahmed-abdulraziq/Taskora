<?php

namespace App\Domain\Erp\Notifications;

use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone their expense was sent back, with the reviewer's note.
 */
class ExpenseReviewed extends Notification
{
    use Queueable;

    public function __construct(public Expense $expense, public string $reviewer, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = [
            'reviewer' => $this->reviewer,
            'amount' => Money::format($this->expense->amount, $this->expense->currency),
            'date' => $this->expense->spent_on->toDateString(),
        ];

        return (new MailMessage)
            ->subject(__('erp.mail.expense.subject', $params))
            ->line(__('erp.mail.expense.body', $params))
            ->line((string) $this->expense->review_note)
            ->action(__('erp.mail.expense.open'), route('erp.expenses.index', ['company' => $this->companySlug]));
    }
}
