<?php

namespace App\Domain\Companies\Notifications;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Invitation;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email with the link to join a company. The plain token exists only
 * in this email; the database keeps its hash.
 */
class CompanyInvitation extends Notification
{
    use Queueable;

    public function __construct(
        public Invitation $invitation,
        public string $token,
        public Company $company,
        public User $inviter,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['inviter' => $this->inviter->name, 'company' => $this->company->name];

        return (new MailMessage)
            ->subject(__('companies.invitation_mail.subject', $params))
            ->greeting(__('companies.invitation_mail.greeting'))
            ->line(__('companies.invitation_mail.body', [
                ...$params,
                'role' => __('companies.roles.'.$this->invitation->role->value),
            ]))
            ->action(__('companies.invitation_mail.action'), route('invitations.show', $this->token))
            ->line(__('companies.invitation_mail.expiry', ['days' => (int) config('taskora.invitations.valid_days', 7)]));
    }
}
