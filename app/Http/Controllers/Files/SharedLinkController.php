<?php

namespace App\Http\Controllers\Files;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileLog;
use App\Domain\Files\Support\FileSettings;
use App\Domain\Files\Support\FileStorage;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A share link sent to an outside email (T-408). No account needed: the
 * link's token is the key. It stops working when it expires, when the
 * share is removed, or when the company turns sharing outside off.
 */
class SharedLinkController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        [$grant, $company, $item] = $this->resolve($token);
        $folder = $item instanceof Folder ? $this->openFolder($request, $item) : null;

        return Inertia::render('files/shared', [
            'token' => $token,
            'company' => ['name' => $company->name, 'logo_url' => $company->logo_url],
            'item' => ['type' => $item->getMorphClass(), 'name' => $item->name],
            'folder' => $folder ? ['id' => $folder->id, 'name' => $folder->name, 'is_top' => $folder->is($item)] : null,
            'parentId' => $folder && ! $folder->is($item) ? $folder->parent_id : null,
            'folders' => $folder
                ? Folder::withoutGlobalScopes()->whereNull('deleted_at')->where('parent_id', $folder->id)->where('restricted', false)->orderBy('name')->get(['id', 'name'])->all()
                : [],
            'files' => collect($folder
                ? File::withoutGlobalScopes()->whereNull('deleted_at')->where('folder_id', $folder->id)->where('restricted', false)->orderBy('name')->get()
                : [$item])
                ->map(fn (File $f) => [
                    'id' => $f->id,
                    'name' => $f->name,
                    'extension' => $f->extension,
                    'size' => $f->size,
                    'previewable' => $f->previewable(),
                    'updated_at' => $f->updated_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'allowDownload' => $grant->allow_download,
            'expiresAt' => $grant->expires_at?->toIso8601String(),
        ]);
    }

    public function download(Request $request, string $token, int $file, FileStorage $storage, FileLog $log): RedirectResponse
    {
        [$grant, , $item] = $this->resolve($token);
        $target = File::withoutGlobalScopes()->whereNull('deleted_at')->findOrFail($file);

        // The file must be the shared one, or inside the shared folder and
        // not locked on the way down.
        $reachable = $item instanceof File
            ? $target->is($item)
            : ! $target->restricted && ($folder = Folder::withoutGlobalScopes()->whereNull('deleted_at')->find($target->folder_id)) && $this->reachable($folder, $item);
        abort_unless($reachable, 404);

        $inline = $request->boolean('inline') && $target->previewable();
        abort_unless($inline || $grant->allow_download, 403);

        $version = $target->currentVersion()->withoutGlobalScopes()->first();
        abort_unless($version !== null, 404);

        $log->record(null, $inline ? FileAction::Viewed : FileAction::Downloaded, $target, ['via' => 'link'], $grant->email);

        return redirect()->away($storage->temporaryUrl($version, $target->name, $inline));
    }

    /**
     * @return array{0: AccessGrant, 1: Company, 2: Folder|File}
     */
    private function resolve(string $token): array
    {
        $grant = AccessGrant::withoutGlobalScopes()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('user_id')
            ->first();

        abort_if(! $grant, 404);
        abort_if($grant->isExpired(), 410);

        $company = Company::query()->find($grant->company_id);
        abort_if(! $company || ! FileSettings::externalSharing($company), 410);

        $item = $grant->subject_type === Folder::MORPH
            ? Folder::withoutGlobalScopes()->whereNull('deleted_at')->find($grant->subject_id)
            : File::withoutGlobalScopes()->whereNull('deleted_at')->find($grant->subject_id);
        abort_if(! $item, 410);

        return [$grant, $company, $item];
    }

    private function openFolder(Request $request, Folder $shared): Folder
    {
        $id = $request->integer('folder');

        if (! $id || $id === $shared->id) {
            return $shared;
        }

        $folder = Folder::withoutGlobalScopes()->whereNull('deleted_at')->find($id);

        return $folder && $this->reachable($folder, $shared) ? $folder : $shared;
    }

    /**
     * Inside the shared folder, with no locked folder in between.
     */
    private function reachable(Folder $folder, Folder $shared): bool
    {
        if (! $folder->isInside($shared)) {
            return false;
        }

        $between = array_slice($folder->ancestorIds(), count($shared->ancestorIds()));

        return ! Folder::withoutGlobalScopes()
            ->whereIn('id', $between)
            ->where(fn ($q) => $q->where('restricted', true)->orWhereNotNull('deleted_at'))
            ->exists();
    }
}
