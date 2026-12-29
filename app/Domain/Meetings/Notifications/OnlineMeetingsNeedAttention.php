<?php

namespace App\Domain\Meetings\Notifications;

use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Models\MeetingConnection;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a company's Owners and Admins that its online meeting connection
 * needs them (T-305, T-307): the organizer has to sign in again, the
 * app's details stopped working, or its secret runs out soon. Until it's
 * fixed, new meetings go on a pasted link and nothing already made breaks.
 */
class OnlineMeetingsNeedAttention extends Notification
{
    use Queueable;

    /**
     * @param  'organizer'|'credentials'|'secret_expiring'  $reason
     */
    public function __construct(public Company $company, public MeetingConnection $meetingConnection, public string $reason) {}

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
            'service' => __('integrations.services.'.$this->meetingConnection->provider->value),
            'vendor' => __('integrations.vendors.'.$this->meetingConnection->provider->value),
            'company' => $this->company->name,
            'date' => $this->meetingConnection->secret_expires_on?->settings(['locale' => app()->getLocale()])->translatedFormat('j F Y') ?? '',
        ];

        return (new MailMessage)
            ->subject(__('integrations.mail.'.$this->reason.'.subject', $params))
            ->line(__('integrations.mail.'.$this->reason.'.body', $params))
            ->line(__('integrations.mail.fallback'))
            ->action(__('integrations.mail.open'), url($this->company->slug.'/integrations'));
    }
}
