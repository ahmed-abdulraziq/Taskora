<?php

namespace App\Domain\Files\Enums;

/**
 * What a row of the file access log (T-409) records.
 */
enum FileAction: string
{
    case Viewed = 'viewed';
    case Downloaded = 'downloaded';
    case Uploaded = 'uploaded';
    case NewVersion = 'new_version';
    case VersionRestored = 'version_restored';
    case Created = 'created';
    case Renamed = 'renamed';
    case Moved = 'moved';
    case Deleted = 'deleted';
    case Restored = 'restored';
    case Purged = 'purged';
    case Shared = 'shared';
    case Unshared = 'unshared';
    case Restricted = 'restricted';
    case Unrestricted = 'unrestricted';
    case AccessRequested = 'access_requested';
    case RequestApproved = 'request_approved';
    case RequestRejected = 'request_rejected';
    case AccessReclaimed = 'access_reclaimed';
    case HandedOver = 'handed_over';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $a) => $a->value, self::cases());
    }
}
