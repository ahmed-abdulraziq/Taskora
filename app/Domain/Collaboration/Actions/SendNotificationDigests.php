<?php

namespace App\Domain\Collaboration\Actions;

use App\Domain\Collaboration\Notifications\NotificationDigest;
use App\Domain\Collaboration\Notifications\WorkNotification;
use App\Domain\Collaboration\Support\NotificationPreferences;
use App\Domain\Companies\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Emails what is still unread a few minutes after it arrived, all of a
 * person's notifications in one email (T-403). Nobody gets an email for
 * something they already saw in the app, or a burst of emails for a burst
 * of changes.
 */
class SendNotificationDigests
{
    public function __construct(private NotificationPreferences $preferences) {}

    /**
     * @return int emails sent
     */
    public function handle(): int
    {
        $kinds = array_flip(WorkNotification::TYPES);

        $rows = DB::table('notifications')
            ->where('notifiable_type', (new User)->getMorphClass())
            ->whereIn('type', array_keys($kinds))
            ->whereNull('read_at')
            ->whereNull('emailed_at')
            ->where('created_at', '<=', now()->subMinutes((int) config('taskora.notifications.digest_minutes', 10)))
            ->orderBy('created_at')
            ->get(['id', 'notifiable_id', 'type', 'data']);

        if ($rows->isEmpty()) {
            return 0;
        }

        $slugs = Company::query()->pluck('slug', 'id');
        $sent = 0;

        foreach ($rows->groupBy('notifiable_id') as $userId => $notifications) {
            $user = User::query()->find((int) $userId);
            $items = [];

            foreach ($notifications as $row) {
                /** @var array<string, mixed> $data */
                $data = (array) json_decode((string) $row->data, true);
                $slug = $slugs[$data['company_id'] ?? 0] ?? null;

                if ($user && $user->anonymized_at === null && $slug && $this->preferences->byEmail($user, $kinds[$row->type])) {
                    $items[] = ['type' => (string) $row->type, 'company' => (string) $slug, 'data' => $data];
                }
            }

            // Marked either way, so each is looked at once.
            DB::table('notifications')->whereIn('id', $notifications->pluck('id'))->update(['emailed_at' => now()]);

            if ($user && $items !== []) {
                $user->notify((new NotificationDigest($items))->locale($user->locale ?: app()->getLocale()));
                $sent++;
            }
        }

        return $sent;
    }
}
