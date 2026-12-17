<?php

namespace App\Domain\Files\Queries;

use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\RequestStatus;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

/**
 * Who can approve access to an item (everyone who manages it), and the
 * requests waiting for one reviewer.
 */
class AccessReviewers
{
    public function __construct(private FileAccess $access) {}

    /**
     * @return BaseCollection<int, User>
     */
    public function for(Folder|File $item): BaseCollection
    {
        return User::query()
            ->whereHas('memberships', fn ($q) => $q->where('company_id', $item->company_id)->where('status', 'active'))
            ->get()
            ->filter(fn (User $user) => $this->access->can($user, $item, AccessLevel::Manage))
            ->values();
    }

    /**
     * Pending requests in the current company that this user can decide.
     *
     * @return Collection<int, AccessRequest>
     */
    public function pendingFor(User $user): Collection
    {
        return AccessRequest::query()
            ->with(['user', 'subject'])
            ->where('status', RequestStatus::Pending)
            ->where('user_id', '!=', $user->id)
            ->latest()
            ->limit(200)
            ->get()
            ->filter(fn (AccessRequest $r) => ($r->subject instanceof Folder || $r->subject instanceof File)
                && ! $r->subject->trashed()
                && $this->access->can($user, $r->subject, AccessLevel::Manage))
            ->values();
    }
}
