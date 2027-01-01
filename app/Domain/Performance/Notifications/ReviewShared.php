<?php

namespace App\Domain\Performance\Notifications;

use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone their manager shared a review with them. What it says staysn * in the app.
 */
class ReviewShared extends Notification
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
            ->subject(__('reviews.mail.shared_subject', $params))
            ->line(__('reviews.mail.shared', $params))
            ->action(__('reviews.mail.open'), route('reviews.show', ['company' => $this->companySlug, 'performanceReview' => $this->reviewId]));
    }
}
