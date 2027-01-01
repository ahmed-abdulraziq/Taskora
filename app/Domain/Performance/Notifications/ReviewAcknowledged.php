<?php

namespace App\Domain\Performance\Notifications;

use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the reviewer that the person read it and answered.
 */
class ReviewAcknowledged extends Notification
{
    use Queueable;

    public function __construct(public int $reviewId, public string $name, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['name' => PlainText::line($this->name, 60)];

        return (new MailMessage)
            ->subject(__('reviews.mail.answered_subject', $params))
            ->line(__('reviews.mail.answered', $params))
            ->action(__('reviews.mail.open'), route('reviews.show', ['company' => $this->companySlug, 'performanceReview' => $this->reviewId]));
    }
}
