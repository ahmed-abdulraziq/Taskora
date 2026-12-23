<?php

namespace App\Domain\Collaboration\Queries;

use App\Domain\Collaboration\Events\NotificationsChanged;
use App\Domain\Collaboration\Notifications\WorkNotification;
use App\Domain\Companies\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Someone's notifications in one company, for the bell and its page
 * (T-403). Chat keeps its own counts and is left out.
 */
class NotificationCenter
{
    public const PAGE = 30;

    public function unread(User $user, Company $company): int
    {
        return $this->query($user, $company)->whereNull('read_at')->count();
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, next: string|null}
     */
    public function page(User $user, Company $company, ?string $before = null, int $limit = self::PAGE): array
    {
        $rows = $this->query($user, $company)
            ->when($before, function (Builder $q) use ($user, $company, $before) {
                $at = $this->query($user, $company)->whereKey($before)->value('created_at');

                $at ? $q->where('created_at', '<', $at) : $q->whereRaw('1 = 0');
            })
            ->latest()
            ->limit($limit + 1)
            ->get();

        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return [
            'items' => $rows->map(fn (DatabaseNotification $n) => $this->present($n, $company))->values()->all(),
            'next' => $more ? (string) $rows->last()?->getKey() : null,
        ];
    }

    /**
     * Marks one as read and gives where it leads, or null when it isn't
     * this person's.
     */
    public function open(User $user, Company $company, string $id): ?string
    {
        $notification = $this->query($user, $company)->whereKey($id)->first();

        if (! $notification) {
            return null;
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
            NotificationsChanged::dispatch($company->id, $user->id);
        }

        return $this->url($notification, $company);
    }

    public function readAll(User $user, Company $company): int
    {
        $count = $this->query($user, $company)->whereNull('read_at')->update(['read_at' => now()]);

        if ($count > 0) {
            NotificationsChanged::dispatch($company->id, $user->id);
        }

        return $count;
    }

    /**
     * @return Builder<DatabaseNotification>
     */
    private function query(User $user, Company $company): Builder
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->whereIn('type', array_values(WorkNotification::TYPES))
            ->where('data->company_id', $company->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(DatabaseNotification $notification, Company $company): array
    {
        return [
            'id' => (string) $notification->getKey(),
            'type' => $notification->type,
            'data' => (object) $notification->data,
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at?->toIso8601String(),
            'url' => $this->url($notification, $company),
        ];
    }

    private function url(DatabaseNotification $notification, Company $company): string
    {
        /** @var array<string, mixed> $data */
        $data = $notification->data;
        $key = is_string($data['project_key'] ?? null) ? $data['project_key'] : null;
        $number = $data['number'] ?? null;

        return match (true) {
            isset($data['meeting_id']) => route('meetings.show', [$company, $data['meeting_id']], false),
            $key !== null && isset($data['github_event_id']) => route('projects.github', [$company, $key], false),
            $key !== null && $number !== null => route('projects.show', [$company, $key, 'task' => $key.'-'.$number], false),
            $key !== null => route('projects.activity', [$company, $key], false),
            default => route('company.dashboard', $company, false),
        };
    }
}
