<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Files\Support\FileStorage;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Identity\Enums\SecurityEventType;
use App\Domain\Identity\Jobs\ExportAccount;
use App\Domain\Identity\Models\SecurityEvent;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A person's own data (T-603): the personal export, and the page shown
 * while an account they asked to delete waits out its grace period.
 */
class AccountDataController extends Controller
{
    /**
     * Starts the personal export; a link comes by email.
     */
    public function export(Request $request): RedirectResponse
    {
        ExportAccount::dispatch($request->user()->id);
        SecurityEvent::record(SecurityEventType::DataExported, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('identity.export.started')]);

        return back();
    }

    /**
     * The export's ZIP, from the signed link in the email, for its person.
     */
    public function download(Request $request, string $export, FileStorage $storage): StreamedResponse
    {
        abort_unless(Str::isUuid($export), 404);

        $path = 'exports/users/'.$request->user()->id.'/'.$export.'.zip';
        $disk = $storage->disk();
        abort_unless($disk->exists($path), 404);

        return response()->streamDownload(function () use ($disk, $path) {
            $stream = $disk->readStream($path);

            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 'taskora-my-data.zip', ['Content-Type' => 'application/zip']);
    }

    /**
     * What someone sees after signing in to an account they asked to
     * delete: when it goes, and a way to keep it.
     */
    public function leaving(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->isLeaving()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/account-leaving', [
            'deletesAt' => $user->deletes_at?->toIso8601String(),
        ]);
    }

    /**
     * Keeps the account, and the companies that closed with it.
     */
    public function keep(Request $request, DeleteAccount $delete): RedirectResponse
    {
        if ($request->user()->isLeaving()) {
            $delete->cancel($request->user());
            Inertia::flash('toast', ['type' => 'success', 'message' => __('identity.leaving.kept')]);
        }

        return redirect()->route('dashboard');
    }
}
