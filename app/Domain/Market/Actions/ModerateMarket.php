<?php

namespace App\Domain\Market\Actions;

use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Market\Enums\ReportReason;
use App\Domain\Market\Enums\ReportSubject;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Models\MarketReport;
use App\Domain\Market\Notifications\MarketNotice;
use App\Domain\Platform\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * What people report on the marketplace, and what the platform does about
 * it: take a page down or put it back, and check who freelancers are. It
 * never decides who is owed money.
 */
class ModerateMarket
{
    public function report(User $reporter, ReportSubject $type, int $id, ReportReason $reason, ?string $body): void
    {
        $subject = match ($type) {
            ReportSubject::Profile => FreelancerProfile::query()->listed()->find($id),
            ReportSubject::Project => MarketProject::withoutGlobalScope(CompanyScope::class)->listed()->find($id),
            ReportSubject::Offer => MarketOffer::withoutGlobalScope(CompanyScope::class)->with('company')->find($id),
        };

        // An offer is between its two sides.
        if (! $subject || ($subject instanceof MarketOffer && $subject->user_id !== $reporter->id
            && ! ($subject->company && $reporter->can('manageMarket', $subject->company)))) {
            abort(404);
        }

        MarketReport::query()->updateOrCreate(
            ['reporter_id' => $reporter->id, 'subject_type' => $type, 'subject_id' => $id, 'handled_at' => null],
            ['reason' => $reason, 'body' => $body],
        );
    }

    public function close(MarketReport $report, User $admin, ?string $note): void
    {
        $report->fill(['handled_at' => now(), 'handled_by' => $admin->id, 'note' => $note])->save();
        PlatformAuditLog::record($admin, 'market.report_closed', $report, array_filter(['reason' => $note]));
    }

    public function hide(FreelancerProfile|MarketProject $subject, User $admin, bool $hidden, ?string $reason): void
    {
        $subject->forceFill(['hidden_at' => $hidden ? now() : null])->save();
        PlatformAuditLog::record($admin, $hidden ? 'market.hidden' : 'market.shown', $subject, array_filter([
            'reason' => $reason, 'name' => $subject instanceof MarketProject ? $subject->title : $subject->slug,
        ]));
    }

    public function decideVerification(FreelancerProfile $profile, User $admin, bool $approved): void
    {
        if ($profile->verify_status === null || $profile->verify_status === 'rejected') {
            throw ValidationException::withMessages(['profile' => __('market.errors.no_verification')]);
        }

        // Also takes back a badge given by mistake.
        $profile->forceFill(['verify_status' => $approved ? 'approved' : 'rejected', 'verified_at' => $approved ? now() : null])->save();
        PlatformAuditLog::record($admin, $approved ? 'market.verified' : 'market.unverified', $profile, ['name' => $profile->slug]);
        $profile->user->notify((new MarketNotice($approved ? 'verified' : 'unverified', '', '', route('freelance.profile')))->locale($profile->user->locale ?? app()->getLocale()));
    }
}
