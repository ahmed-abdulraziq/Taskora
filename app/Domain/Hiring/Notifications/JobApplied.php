<?php

namespace App\Domain\Hiring\Notifications;

use App\Domain\Hiring\Models\JobApplication;
use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever hires for a job that someone applied.
 */
class JobApplied extends Notification
{
    use Queueable;

    public function __construct(public JobApplication $application, public string $job, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['name' => PlainText::line($this->application->name, 60), 'job' => PlainText::line($this->job, 80)];

        return (new MailMessage)
            ->subject(__('hiring.mail.applied_subject', $params))
            ->line(__('hiring.mail.applied_body', $params))
            ->action(__('hiring.mail.open'), route('hiring.applications.show', [
                'company' => $this->companySlug, 'jobOpening' => $this->application->job_opening_id, 'application' => $this->application->id,
            ]));
    }
}
