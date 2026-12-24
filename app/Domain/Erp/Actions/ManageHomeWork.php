<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\Erp\Notifications\PeopleRequestReviewed;
use App\Domain\Erp\Notifications\PeopleRequestSent;
use App\Domain\Erp\Support\People;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Working from home: asked for by its person, answered by whoever decides
 * on their leave, or written down for them. While it's approved they
 * clock in from anywhere on its days.
 */
class ManageHomeWork
{
    public function __construct(private People $people, private CompanyCalendar $calendar) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function request(Company $company, User $user, array $data): HomeRequest
    {
        $request = $this->write($company, $user->id, $user, $data);

        foreach ($this->people->reviewersOf($user->id) as $reviewer) {
            $reviewer->notify((new PeopleRequestSent('home', $this->mail($request, $user->name, $reviewer->locale ?? $company->locale), $company->slug))->locale($reviewer->locale ?? $company->locale));
        }

        return $request;
    }

    /**
     * Written down for someone by whoever looks after them, approved at once.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(Company $company, int $personId, User $actor, array $data): HomeRequest
    {
        return DB::transaction(fn () => $this->approve($this->write($company, $personId, $actor, $data), $actor));
    }

    public function approve(HomeRequest $request, User $reviewer): HomeRequest
    {
        return $this->decide($request, $reviewer, LeaveStatus::Approved, null);
    }

    public function reject(HomeRequest $request, User $reviewer, string $note): HomeRequest
    {
        return $this->decide($request, $reviewer, LeaveStatus::Rejected, $note);
    }

    /**
     * Taken back before the answer, or ended after it. The days already
     * worked from home stay as they were recorded.
     */
    public function cancel(HomeRequest $request, User $actor, ?string $note = null): HomeRequest
    {
        return $this->decide($request, $actor, LeaveStatus::Cancelled, $note);
    }

    private function decide(HomeRequest $request, User $actor, LeaveStatus $to, ?string $note): HomeRequest
    {
        $request = DB::transaction(function () use ($request, $actor, $to, $note) {
            $request = HomeRequest::query()->lockForUpdate()->findOrFail($request->id);
            $approved = $request->status === LeaveStatus::Approved;

            if ($request->status !== LeaveStatus::Submitted && ! ($approved && $to === LeaveStatus::Cancelled)) {
                throw ValidationException::withMessages(['home' => __('erp.errors.request_decided')]);
            }

            $request->forceFill(['status' => $to, 'review_note' => $note]);

            // Someone taking back their own request isn't a review.
            if ($to !== LeaveStatus::Cancelled || $actor->id !== $request->user_id) {
                $request->forceFill(['reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            }

            $request->save();

            if ($to === LeaveStatus::Approved || $approved) {
                AuditLog::record($actor, $approved ? 'erp.home_cancelled' : 'erp.home_approved', $request, [
                    'user_id' => $request->user_id, 'from' => $request->starts_on->toDateString(), 'to' => $request->ends_on?->toDateString() ?? '-',
                ]);
            }

            return $request;
        });
        $person = $request->user()->first();

        if ($person && $person->id !== $actor->id) {
            $company = $request->company()->firstOrFail();
            $locale = $person->locale ?? $company->locale;
            $person->notify((new PeopleRequestReviewed('home', $to->value, $this->mail($request, $actor->name, $locale), $note, $company->slug))->locale($locale));
        }

        return $request;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(Company $company, int $personId, User $by, array $data): HomeRequest
    {
        if ($data['starts_on'] < $this->calendar->today()->toDateString()) {
            throw ValidationException::withMessages(['starts_on' => __('erp.errors.home_past')]);
        }

        $weekdays = array_map('intval', $data['weekdays'] ?? []);
        sort($weekdays);
        $request = new HomeRequest([
            'company_id' => $company->id,
            'user_id' => $personId,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
            'weekdays' => $weekdays === [] || count($weekdays) === 7 ? null : $weekdays,
            'reason' => $data['reason'] ?? null,
            'status' => LeaveStatus::Submitted,
            'created_by' => $by->id,
        ]);

        if (! $this->meets($request, null)) {
            throw ValidationException::withMessages(['weekdays' => __('erp.errors.home_no_days')]);
        }

        return DB::transaction(function () use ($company, $personId, $request) {
            $this->people->lock($company->id, $personId);
            $others = HomeRequest::query()->where('user_id', $personId)
                ->whereIn('status', [LeaveStatus::Submitted->value, LeaveStatus::Approved->value])
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $request->starts_on->toDateString()))
                ->get();

            if ($others->contains(fn (HomeRequest $other) => $this->meets($request, $other))) {
                throw ValidationException::withMessages(['starts_on' => __('erp.errors.home_clash')]);
            }

            $request->save();

            return $request;
        });
    }

    /**
     * Whether it has any day at all, or any in common with another. A week
     * from where both have begun tells.
     */
    private function meets(HomeRequest $request, ?HomeRequest $other): bool
    {
        $from = max($request->starts_on->toDateString(), $other?->starts_on->toDateString() ?? '');

        for ($i = 0, $date = $this->calendar->date($from); $i < 7; $i++, $date = $date->addDay()) {
            if ($request->covers($date) && ($other === null || $other->covers($date))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private function mail(HomeRequest $request, string $by, string $locale): array
    {
        $from = $request->starts_on->toDateString();
        $to = $request->ends_on?->toDateString();
        $days = collect($request->weekdays ?? [])
            // 4 January 2027 is a Monday.
            ->map(fn (int $day) => CarbonImmutable::parse('2027-01-03')->addDays($day)->settings(['locale' => $locale])->dayName);

        return [
            'name' => $by,
            'when' => __($to === null ? 'erp.home_when.open' : ($to === $from ? 'erp.home_when.day' : 'erp.home_when.range'), ['from' => $from, 'to' => (string) $to], $locale)
                .($days->isEmpty() ? '' : ' ('.$days->join($locale === 'ar' ? '، ' : ', ').')'),
        ];
    }
}
