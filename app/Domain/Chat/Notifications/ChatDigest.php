<?php

namespace App\Domain\Chat\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One email with the direct messages and mentions someone hasn't read in
 * the app (T-413).
 */
class ChatDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, array{from: string|null, room: string|null, preview: string, reason: string}>  $items
     */
    public function __construct(public array $items, public string $url) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(trans_choice('chat.mail.digest_subject', count($this->items), ['count' => count($this->items)]))
            ->line(__('chat.mail.digest_intro'));

        foreach (array_slice($this->items, 0, 10) as $item) {
            $where = $item['room'] ? ' · #'.$item['room'] : '';
            $mail->line('**'.($item['from'] ?? __('chat.someone')).$where.':** '.$item['preview']);
        }

        if (count($this->items) > 10) {
            $mail->line(__('chat.mail.digest_more', ['count' => count($this->items) - 10]));
        }

        return $mail->action(__('chat.mail.open'), $this->url);
    }
}
