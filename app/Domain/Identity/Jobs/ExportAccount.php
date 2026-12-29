<?php

namespace App\Domain\Identity\Jobs;

use App\Domain\Identity\Actions\ExportPersonalData;
use App\Domain\Identity\Notifications\AccountExportReady;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\URL;

/**
 * Builds someone's personal export in the background and emails them a
 * link to it (T-603).
 */
class ExportAccount implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $userId) {}

    public function handle(ExportPersonalData $export): void
    {
        $user = User::query()->find($this->userId);

        if (! $user || $user->anonymized_at !== null) {
            return;
        }

        $path = $export->handle($user);
        $link = URL::temporarySignedRoute('profile.export.download', now()->addHours((int) config('taskora.deletion.export_link_hours', 48)), [
            'export' => basename($path, '.zip'),
        ]);

        $user->notify((new AccountExportReady($link))->locale($user->locale ?? app()->getLocale()));
    }
}
