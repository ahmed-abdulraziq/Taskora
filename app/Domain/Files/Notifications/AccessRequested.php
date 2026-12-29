<?php

namespace App\Domain\Files\Notifications;

use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever manages a file or folder that someone asked for access.
 */
class AccessRequested extends Notification
{
    use Queueable;

    public function __construct(public AccessRequest $request, public Folder|File $item, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['name' => $this->request->user->name, 'item' => $this->item->name, 'level' => __('files.levels.'.$this->request->level->value)];

        $mail = (new MailMessage)
            ->subject(__('files.mail.requested.subject', $params))
            ->line(__('files.mail.requested.body', $params));

        if ($this->request->message) {
            $mail->line('“'.$this->request->message.'”');
        }

        return $mail->action(__('files.mail.review'), url($this->companySlug.'/approvals'));
    }
}
