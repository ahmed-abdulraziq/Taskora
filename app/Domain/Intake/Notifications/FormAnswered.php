<?php

namespace App\Domain\Intake\Notifications;

use App\Domain\Intake\Models\FormEntry;
use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever looks after a form that someone filled it in.
 */
class FormAnswered extends Notification
{
    use Queueable;

    public function __construct(public FormEntry $entry, public string $form, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['name' => PlainText::line($this->entry->name, 60), 'form' => PlainText::line($this->form, 80)];

        return (new MailMessage)
            ->subject(__('intake.mail.subject', $params))
            ->line(__('intake.mail.body', $params))
            ->line(PlainText::line($this->entry->message, 300))
            ->action(__('intake.mail.open'), route('forms.show', ['company' => $this->companySlug, 'requestForm' => $this->entry->request_form_id]));
    }
}
