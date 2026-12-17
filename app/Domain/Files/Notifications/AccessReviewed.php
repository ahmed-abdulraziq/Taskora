<?php

namespace App\Domain\Files\Notifications;

use App\Domain\Files\Enums\RequestStatus;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone whether their access request was approved.
 */
class AccessReviewed extends Notification
{
    use Queueable;

    public function __construct(public AccessRequest $request, public Folder|File $item, public string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $approved = $this->request->status === RequestStatus::Approved;
        $key = $approved ? 'approved' : 'rejected';
        $params = ['item' => $this->item->name, 'reviewer' => $this->request->reviewer?->name ?? ''];

        $mail = (new MailMessage)
            ->subject(__("files.mail.{$key}.subject", $params))
            ->line(__("files.mail.{$key}.body", $params));

        return $approved ? $mail->action(__('files.mail.open'), $this->url) : $mail;
    }
}
