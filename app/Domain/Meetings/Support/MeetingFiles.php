<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Meetings\Models\Meeting;

/**
 * A meeting's files live in the file library (T-311, T-406): a locked
 * folder inside the project's folder (or Company files for a meeting
 * without a project), open only to the attendees. The organizer manages
 * it; attendees from the company can add and edit files.
 */
class MeetingFiles
{
    public function __construct(private FolderRoots $roots, private FileAccess $access, private MeetingMail $mail) {}

    public function folder(Meeting $meeting): Folder
    {
        if ($meeting->folder_id && ($folder = Folder::query()->find($meeting->folder_id))) {
            return $folder;
        }

        $meeting->loadMissing(['project', 'company']);
        $parent = $meeting->project ? $this->roots->project($meeting->project) : $this->roots->company($meeting->company);
        $base = $meeting->title.' · '.$this->mail->localDate($meeting);
        $name = $base;

        for ($i = 2; Folder::query()->where('parent_id', $parent->id)->where('name', $name)->exists(); $i++) {
            $name = $base.' ('.$i.')';
        }

        $folder = Folder::query()->create([
            'company_id' => $meeting->company_id,
            'parent_id' => $parent->id,
            'kind' => FolderKind::Folder,
            'name' => $name,
            'restricted' => true,
            'created_by' => $meeting->organizer_id,
        ]);

        $meeting->forceFill(['folder_id' => $folder->id])->saveQuietly();
        $this->syncAccess($meeting);

        return $folder;
    }

    /**
     * Shares the folder with the attendees from the company, and takes it
     * back from people who were removed from the meeting.
     */
    public function syncAccess(Meeting $meeting): void
    {
        if (! $meeting->folder_id) {
            return;
        }

        $userIds = $meeting->attendees()->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $userIds = array_values(array_unique([$meeting->organizer_id, ...$userIds]));

        $grants = AccessGrant::query()
            ->where('subject_type', Folder::MORPH)
            ->where('subject_id', $meeting->folder_id)
            ->whereNotNull('user_id')
            ->get();

        foreach ($grants as $grant) {
            if (! in_array($grant->user_id, $userIds, true)) {
                $grant->delete();
            }
        }

        foreach ($userIds as $userId) {
            AccessGrant::query()->updateOrCreate(
                ['subject_type' => Folder::MORPH, 'subject_id' => $meeting->folder_id, 'user_id' => $userId],
                [
                    'company_id' => $meeting->company_id,
                    'level' => $userId === $meeting->organizer_id ? AccessLevel::Manage : AccessLevel::Edit,
                    'allow_download' => true,
                    'expires_at' => null,
                    'granted_by' => $meeting->organizer_id,
                ],
            );
        }

        $this->access->flush();
    }
}
