<?php

namespace App\Domain\Files\Notifications;

use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone a file or folder was shared with them: a member or Guest
 * gets a link into the company, an outside email gets the share link.
 */
class ItemShared extends Notification
{
    use Queueable;

    public function __construct(
        public Folder|File $item,
        public AccessGrant $grant,
        public User $sharer,
        public string $url,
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
        $params = ['sharer' => $this->sharer->name, 'name' => $this->item->name];
        $mail = (new MailMessage)
            ->subject(__('files.mail.shared.subject', $params))
            ->line(__('files.mail.shared.body', $params))
            ->line(__('files.levels.'.$this->grant->level->value));

        if ($this->grant->expires_at) {
            $mail->line(__('files.mail.shared.expires', ['date' => $this->grant->expires_at->toDateString()]));
        }

        return $mail->action(__('files.mail.open'), $this->url);
    }
}
