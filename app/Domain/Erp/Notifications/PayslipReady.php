<?php

namespace App\Domain\Erp\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone their payslip is ready. Its amounts stay in the app.
 */
class PayslipReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $month, public string $companySlug, public string $companyName) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['month' => CarbonImmutable::parse($this->month)->settings(['locale' => app()->getLocale()])->isoFormat('MMMM YYYY'), 'company' => $this->companyName];

        return (new MailMessage)
            ->subject(__('erp.mail.payslip.subject', $params))
            ->line(__('erp.mail.payslip.body', $params))
            ->action(__('erp.mail.payslip.open'), route('erp.payslips.index', ['company' => $this->companySlug]));
    }
}
