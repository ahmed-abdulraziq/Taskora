<?php

namespace App\Domain\Chat\Support;

use App\Domain\Chat\Enums\RoomSource;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Companies\Models\Department;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Projects\Models\Project;
use App\Models\User;

/**
 * Files sent in chat live in the file library (T-412, T-406). A project
 * or department room keeps them in a "Chat" folder inside the project's
 * or department's folder, so the same people can open them. A public room
 * uses an open folder in Company files. Direct chats, groups and private
 * rooms use a locked folder shared only with the people in them.
 */
class ChatFiles
{
    public function __construct(
        private FolderRoots $roots,
        private FileAccess $files,
        private ChatAccess $access,
    ) {}

    public function folder(Conversation $conversation, User $by): Folder
    {
        if ($conversation->folder_id && ($folder = Folder::query()->find($conversation->folder_id))) {
            return $folder;
        }

        $conversation->loadMissing('company');
        $parent = match ($conversation->source_type) {
            RoomSource::Project => $this->roots->project(Project::query()->findOrFail($conversation->source_id)),
            RoomSource::Department => $this->roots->department(Department::query()->findOrFail($conversation->source_id)),
            default => $this->roots->company($conversation->company),
        };
        $base = $conversation->source_type ? __('chat.folder') : __('chat.folder').' · '.($conversation->name ?: '#'.$conversation->id);
        $name = $base;

        for ($i = 2; Folder::query()->where('parent_id', $parent->id)->where('name', $name)->exists(); $i++) {
            $name = $base.' ('.$i.')';
        }

        $folder = Folder::query()->create([
            'company_id' => $conversation->company_id,
            'parent_id' => $parent->id,
            'kind' => FolderKind::Folder,
            'name' => $name,
            'restricted' => $this->locked($conversation),
            'created_by' => $by->id,
        ]);

        $conversation->forceFill(['folder_id' => $folder->id])->saveQuietly();
        $this->syncAccess($conversation);

        return $folder;
    }

    /**
     * Shares a locked chat folder with the people in the chat, and takes
     * it back from people who left.
     */
    public function syncAccess(Conversation $conversation): void
    {
        if (! $conversation->folder_id || ! $this->locked($conversation)) {
            return;
        }

        $userIds = $this->access->audience($conversation);

        AccessGrant::query()
            ->where('subject_type', Folder::MORPH)
            ->where('subject_id', $conversation->folder_id)
            ->whereNotNull('user_id')
            ->whereNotIn('user_id', $userIds === [] ? [0] : $userIds)
            ->delete();

        foreach ($userIds as $userId) {
            AccessGrant::query()->updateOrCreate(
                ['subject_type' => Folder::MORPH, 'subject_id' => $conversation->folder_id, 'user_id' => $userId],
                [
                    'company_id' => $conversation->company_id,
                    'level' => AccessLevel::Edit,
                    'allow_download' => true,
                    'expires_at' => null,
                    'granted_by' => $conversation->created_by,
                ],
            );
        }

        $this->files->flush();
    }

    private function locked(Conversation $conversation): bool
    {
        return $conversation->source_type === null && ! $conversation->isPublicRoom();
    }
}
