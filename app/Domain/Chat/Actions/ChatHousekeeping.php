<?php

namespace App\Domain\Chat\Actions;

use App\Domain\Chat\Models\Message;
use App\Domain\Chat\Notifications\ChatDigest;
use App\Domain\Chat\Notifications\ChatMessageNotification;
use App\Domain\Chat\Support\ChatSettings;
use App\Domain\Companies\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled chat work: deleting messages past the company's retention
 * (T-414, daily) and emailing unread direct messages and mentions as one
 * digest to people who haven't seen them in the app (T-413).
 */
class ChatHousekeeping
{
    /** Notifications wait this long in the app before they're emailed. */
    public const DIGEST_AFTER_MINUTES = 10;

    public function __construct(private ChatSettings $settings) {}

    /**
     * @return int messages deleted
     */
    public function prune(): int
    {
        $deleted = 0;

        Company::query()->whereNotNull('settings')->each(function (Company $company) use (&$deleted) {
            $days = $this->settings->for($company)['retention_days'];

            if (! $days) {
                return;
            }

            $deleted += Message::query()->withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('created_at', '<', now()->subDays($days))
                ->forceDelete();
        });

        return $deleted;
    }

    /**
     * @return int digests sent
     */
    public function digest(): int
    {
        $rows = DB::table('notifications')
            ->where('type', ChatMessageNotification::class)
            ->where('notifiable_type', (new User)->getMorphClass())
            ->whereNull('read_at')
            ->whereNull('emailed_at')
            ->where('created_at', '<=', now()->subMinutes(self::DIGEST_AFTER_MINUTES))
            ->orderBy('created_at')
            ->get(['id', 'notifiable_id', 'data']);

        $sent = 0;

        foreach ($rows->groupBy('notifiable_id') as $userId => $notifications) {
            $user = User::query()->find((int) $userId);

            if (! $user) {
                continue;
            }

            $items = [];
            $companyId = null;

            foreach ($notifications as $row) {
                /** @var array{company_id?: int, from?: string|null, room?: string|null, preview?: string, reason?: string} $data */
                $data = (array) json_decode((string) $row->data, true);
                $companyId ??= $data['company_id'] ?? null;
                $items[] = [
                    'from' => $data['from'] ?? null,
                    'room' => $data['room'] ?? null,
                    'preview' => (string) ($data['preview'] ?? ''),
                    'reason' => (string) ($data['reason'] ?? 'direct'),
                ];
            }

            $slug = $companyId ? Company::query()->whereKey($companyId)->value('slug') : null;
            $locale = $user->locale ?: app()->getLocale();
            $user->notify((new ChatDigest($items, url(($slug ?? '').'/chat')))->locale($locale));

            DB::table('notifications')->whereIn('id', $notifications->pluck('id'))->update(['emailed_at' => now()]);
            $sent++;
        }

        return $sent;
    }
}
