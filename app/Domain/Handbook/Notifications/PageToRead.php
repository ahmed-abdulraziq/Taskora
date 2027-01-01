<?php

namespace App\Domain\Handbook\Notifications;

use App\Domain\Handbook\Enums\PageKind;
use App\Domain\Shared\Support\PlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone there's an announcement or a page to read. What it says
 * stays in the app.
 */
class PageToRead extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $pageId, public string $title, public PageKind $kind, public string $company, public string $companySlug) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['title' => PlainText::line($this->title, 100), 'company' => PlainText::line($this->company, 80)];

        return (new MailMessage)
            ->subject(__("handbook.mail.{$this->kind->value}_subject", $params))
            ->line(__("handbook.mail.{$this->kind->value}", $params))
            ->action(__('handbook.mail.open'), route('handbook.show', ['company' => $this->companySlug, 'companyPage' => $this->pageId]));
    }
}
