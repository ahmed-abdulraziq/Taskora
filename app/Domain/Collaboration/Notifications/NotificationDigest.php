<?php

namespace App\Domain\Collaboration\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One email with someone's unread notifications (T-403), sent from the
 * queue in their language.
 */
class NotificationDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /** The most listed; the rest are counted. */
    public const SHOWN = 10;

    /**
     * @param  array<int, array{type: string, company: string, data: array<string, mixed>}>  $items
     */
    public function __construct(public array $items) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->items);
        $first = $this->items[0];
        $mail = (new MailMessage)->subject($count === 1
            ? $this->line($first)
            : trans_choice('collaboration.mail.subject', $count, ['count' => $count]));

        if ($count > 1) {
            $mail->line(__('collaboration.mail.intro'));
        }

        foreach (array_slice($this->items, 0, self::SHOWN) as $item) {
            $mail->line('['.$this->line($item).']('.$this->url($item).')');

            if (is_string($item['data']['excerpt'] ?? null) && $item['data']['excerpt'] !== '') {
                $mail->line('> '.$item['data']['excerpt']);
            }
        }

        if ($count > self::SHOWN) {
            $mail->line(__('collaboration.mail.more', ['count' => $count - self::SHOWN]));
        }

        return $mail->action(__('collaboration.mail.open'), url($first['company'].'/notifications'));
    }

    /**
     * @param  array{type: string, company: string, data: array<string, mixed>}  $item
     */
    private function line(array $item): string
    {
        $data = $item['data'];
        $ref = isset($data['project_key'], $data['number']) ? $data['project_key'].'-'.$data['number'] : ($data['project_key'] ?? '');

        $line = $item['type'] === 'task.assigned' && ($data['count'] ?? 1) > 1 ? 'task.assigned_many' : $item['type'];

        return (string) __('collaboration.mail.lines.'.$line, [
            'count' => $data['count'] ?? '',
            'by' => $data['by'] ?? __('collaboration.someone'),
            'ref' => $ref,
            'title' => $data['title'] ?? $data['ref'] ?? '',
            'date' => $data['due_on'] ?? '',
            'repository' => $data['repository'] ?? '',
        ]);
    }

    /**
     * @param  array{type: string, company: string, data: array<string, mixed>}  $item
     */
    private function url(array $item): string
    {
        $data = $item['data'];
        $key = $data['project_key'] ?? null;

        if (! is_string($key)) {
            return url($item['company'].'/notifications');
        }

        if (isset($data['github_event_id'])) {
            return route('projects.github', [$item['company'], $key]);
        }

        return isset($data['number'])
            ? route('projects.show', [$item['company'], $key, 'task' => $key.'-'.$data['number']])
            : route('projects.activity', [$item['company'], $key]);
    }
}
