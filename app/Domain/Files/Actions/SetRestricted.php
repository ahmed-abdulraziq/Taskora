<?php

namespace App\Domain\Files\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FileLog;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Locks a folder or file (Restricted): nothing above it reaches in any
 * more, only the people named on it. Whoever locks it is named as a
 * manager, so they don't lock themselves out.
 *
 * The company Owner can always take back access to a locked folder
 * (reclaim); that goes to the audit log.
 */
class SetRestricted
{
    public function __construct(private FileAccess $access, private FileLog $log) {}

    public function handle(Folder|File $item, User $actor, bool $restricted): void
    {
        if ($item instanceof Folder && $item->isRoot()) {
            throw ValidationException::withMessages(['restricted' => __('files.errors.root_fixed')]);
        }

        if ($item->restricted === $restricted) {
            return;
        }

        if ($restricted) {
            $this->nameAsManager($item, $actor);
        }

        $item->forceFill(['restricted' => $restricted])->save();
        $this->access->flush();
        $this->log->record($actor, $restricted ? FileAction::Restricted : FileAction::Unrestricted, $item);
    }

    public function reclaim(Folder|File $item, User $owner): void
    {
        $this->nameAsManager($item, $owner);
        $this->access->flush();

        AuditLog::record($owner, 'files.access_reclaimed', $item, ['name' => $item->name]);
        $this->log->record($owner, FileAction::AccessReclaimed, $item);
    }

    private function nameAsManager(Folder|File $item, User $user): void
    {
        AccessGrant::query()->updateOrCreate(
            ['subject_type' => $item->getMorphClass(), 'subject_id' => $item->id, 'user_id' => $user->id],
            ['company_id' => $item->company_id, 'level' => AccessLevel::Manage, 'expires_at' => null, 'allow_download' => true, 'granted_by' => $user->id],
        );
    }
}
