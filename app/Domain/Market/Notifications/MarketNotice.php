<?php

namespace App\Domain\Market\Notifications;

use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Something happened to an offer or an agreement on the marketplace.
 */
class MarketNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $key  under market.mail
     * @param  string  $who  the other side's name
     * @param  string|null  $words  what they wrote, shown as plain text
     */
    public function __construct(public string $key, public string $project, public string $who, public string $url, public ?string $words = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['project' => PlainText::line($this->project, 80), 'who' => PlainText::line($this->who, 60)];
        $mail = (new MailMessage)->subject(__("market.mail.{$this->key}_subject", $params))->line(__("market.mail.{$this->key}", $params));
        $words = PlainText::line($this->words, 300);

        if ($words !== '') {
            $mail->line(__('market.mail.words', ['words' => $words]));
        }

        return $mail->action(__('market.mail.open'), $this->url);
    }
}
