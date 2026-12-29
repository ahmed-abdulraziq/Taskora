<?php

namespace App\Domain\Files\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Enums\RequestStatus;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Notifications\AccessRequested;
use App\Domain\Files\Notifications\AccessReviewed;
use App\Domain\Files\Queries\AccessReviewers;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FileLinks;
use App\Domain\Files\Support\FileLog;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Access requests (T-408): someone without (enough) access asks; whoever
 * manages the item (its owner, the project lead, an admin) approves, which
 * shares it with them, or rejects. Both sides get an email.
 */
class ManageAccessRequest
{
    public function __construct(
        private FileAccess $access,
        private AccessReviewers $reviewers,
        private ShareItem $share,
        private FileLog $log,
    ) {}

    public function request(Folder|File $item, User $user, AccessLevel $level, ?string $message = null): AccessRequest
    {
        $membership = Membership::query()
            ->where('company_id', $item->company_id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->firstOrFail();

        if ($item->trashed()) {
            throw ValidationException::withMessages(['item' => __('files.errors.in_trash')]);
        }

        if ($membership->role === CompanyRole::Guest && ! in_array($level, AccessLevel::forGuests(), true)) {
            throw ValidationException::withMessages(['level' => __('files.errors.guest_level')]);
        }

        if ($this->access->levelFor($user, $item)?->includes($level)) {
            throw ValidationException::withMessages(['level' => __('files.errors.already_have')]);
        }

        $request = AccessRequest::query()->updateOrCreate(
            [
                'subject_type' => $item->getMorphClass(),
                'subject_id' => $item->id,
                'user_id' => $user->id,
                'status' => RequestStatus::Pending,
            ],
            ['company_id' => $item->company_id, 'level' => $level, 'message' => $message],
        );

        $this->log->record($user, FileAction::AccessRequested, $item, ['level' => $level->value]);

        $company = Company::query()->findOrFail($item->company_id);
        Notification::send(
            $this->reviewers->for($item)->reject(fn (User $u) => $u->is($user)),
            new AccessRequested($request->load('user'), $item, $company->slug),
        );

        return $request;
    }

    public function approve(AccessRequest $request, User $reviewer, ?AccessLevel $level = null): void
    {
        $item = $this->pending($request);

        $this->share->handle($item, $reviewer, [
            'user_id' => $request->user_id,
            'level' => ($level ?? $request->level)->value,
            'notify' => false,
        ]);

        $this->close($request, $reviewer, RequestStatus::Approved, $item);
    }

    public function reject(AccessRequest $request, User $reviewer): void
    {
        $this->close($request, $reviewer, RequestStatus::Rejected, $this->pending($request));
    }

    private function pending(AccessRequest $request): Folder|File
    {
        $item = $request->subject;

        if ($request->status !== RequestStatus::Pending || ! ($item instanceof Folder || $item instanceof File)) {
            throw ValidationException::withMessages(['request' => __('files.errors.request_closed')]);
        }

        return $item;
    }

    private function close(AccessRequest $request, User $reviewer, RequestStatus $status, Folder|File $item): void
    {
        $request->forceFill(['status' => $status, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()])->save();

        $this->log->record($reviewer, $status === RequestStatus::Approved ? FileAction::RequestApproved : FileAction::RequestRejected, $item, [
            'for' => $request->user->name,
        ]);

        $company = Company::query()->findOrFail($item->company_id);
        $request->user->notify(new AccessReviewed($request->load('reviewer'), $item, FileLinks::item($company->slug, $item)));
    }
}
