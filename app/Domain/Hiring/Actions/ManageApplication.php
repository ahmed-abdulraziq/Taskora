<?php

namespace App\Domain\Hiring\Actions;

use App\Domain\Companies\Actions\InviteMember;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Files\Support\PrivateUploads;
use App\Domain\Hiring\Enums\HiringStage;
use App\Domain\Hiring\Models\JobApplication;
use App\Domain\Hiring\Models\JobApplicationNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes an application through its stages, up to adding the person to
 * the company.
 */
class ManageApplication
{
    public function __construct(private InviteMember $invite, private PrivateUploads $uploads) {}

    /**
     * Changing one's mind about a hire takes their invitation back, until
     * they've joined.
     */
    public function move(JobApplication $application, User $actor, HiringStage $stage): JobApplication
    {
        return DB::transaction(function () use ($application, $actor, $stage) {
            $locked = $this->locked($application);

            if ($locked->stage === $stage) {
                return $locked;
            }

            if ($stage === HiringStage::Hired) {
                throw ValidationException::withMessages(['stage' => __('hiring.errors.hire')]);
            }

            if ($locked->stage === HiringStage::Hired) {
                if (! $locked->invitation || $locked->invitation->accepted_at !== null) {
                    throw ValidationException::withMessages(['stage' => __('hiring.errors.joined')]);
                }

                $locked->invitation->delete();
                $locked->invitation_id = null;
            }

            return $this->to($locked, $actor, $stage);
        });
    }

    /**
     * Invites the person as a Member with the job's title and department:
     * they're an employee once they open the email and accept.
     */
    public function hire(Company $company, JobApplication $application, Membership $actor): JobApplication
    {
        return DB::transaction(function () use ($company, $application, $actor) {
            $locked = $this->locked($application);

            if ($locked->stage === HiringStage::Hired) {
                throw ValidationException::withMessages(['stage' => __('hiring.errors.hired')]);
            }

            $member = $company->memberships()->where('status', MemberStatus::Active)
                ->whereHas('user', fn ($q) => $q->where('email', $locked->email))->exists();

            // Someone already in the company took another job in it.
            if (! $member) {
                $invitation = $this->invite->handle($company, $actor, [
                    'email' => $locked->email,
                    'name' => $locked->name,
                    'role' => CompanyRole::Member,
                    'job_title' => $locked->job->title,
                    'department_id' => $locked->job->department_id,
                ]);
                $locked->invitation_id = $invitation->id;
            }

            return $this->to($locked, $actor->user, HiringStage::Hired);
        });
    }

    public function note(JobApplication $application, User $actor, string $body): JobApplicationNote
    {
        return $application->notes()->create(['company_id' => $application->company_id, 'user_id' => $actor->id, 'body' => trim($body)]);
    }

    public function delete(JobApplication $application): void
    {
        $application->delete();
        $this->uploads->forget($application->cv_disk, $application->cv_path);
    }

    private function locked(JobApplication $application): JobApplication
    {
        return JobApplication::query()->with(['invitation', 'job'])->lockForUpdate()->findOrFail($application->id);
    }

    private function to(JobApplication $application, User $actor, HiringStage $stage): JobApplication
    {
        $application->stage = $stage;
        $application->save();
        $application->notes()->create(['company_id' => $application->company_id, 'user_id' => $actor->id, 'stage' => $stage]);

        return $application;
    }
}
