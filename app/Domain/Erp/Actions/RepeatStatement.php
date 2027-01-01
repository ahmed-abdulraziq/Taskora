<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\LineKind;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\StatementRepeat;
use App\Domain\Erp\Notifications\StatementsReady;
use App\Domain\Erp\Support\Erp;
use App\Domain\Tasks\Enums\RepeatFrequency;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Statements that repeat, for a client who pays the same every month. On
 * its day a draft is copied from the latest one issued, so a new price
 * carries on, and someone is told to look at it. Nothing is issued or
 * sent on its own.
 */
class RepeatStatement
{
    /** @var list<RepeatFrequency> */
    public const FREQUENCIES = [RepeatFrequency::Monthly, RepeatFrequency::Quarterly, RepeatFrequency::Yearly];

    public function __construct(private CurrentCompany $current) {}

    /**
     * @param  array{frequency: string, starts_on: string, ends_on?: string|null, covers?: string|null}  $data
     */
    public function set(ErpDocument $document, User $actor, array $data): StatementRepeat
    {
        return DB::transaction(function () use ($document, $actor, $data) {
            $document = ErpDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($document->isQuote() || $document->status === DocumentStatus::Void) {
                throw ValidationException::withMessages(['document' => __('erp.errors.repeat_statement')]);
            }

            // Hours are billed once; copying them would bill them again.
            if ($document->lines()->where('kind', '!=', LineKind::Item->value)->exists()) {
                throw ValidationException::withMessages(['document' => __('erp.errors.repeat_hours')]);
            }

            $repeat = StatementRepeat::query()->find($document->repeat_id) ?? new StatementRepeat(['company_id' => $document->company_id]);
            $repeat->fill([
                'frequency' => $data['frequency'],
                'covers' => $data['covers'] ?? null,
                'anchor_on' => $data['starts_on'],
                'step' => 0,
                'next_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'] ?? null,
                'created_by' => $actor->id,
            ])->save();
            $document->forceFill(['repeat_id' => $repeat->id])->save();

            return $repeat;
        });
    }

    /**
     * The statements made so far stay.
     */
    public function stop(ErpDocument $document): void
    {
        StatementRepeat::query()->whereKey($document->repeat_id)->delete();
    }

    /**
     * Makes every draft whose day has come, in each company's time zone.
     *
     * @return int drafts made
     */
    public function due(): int
    {
        $made = 0;

        foreach (ErpSettings::withoutGlobalScopes()->whereNotNull('enabled_at')->pluck('company_id') as $companyId) {
            $company = Company::query()->whereKey($companyId)->first();

            if ($company) {
                $made += (int) $this->current->runAs($company, fn () => $this->dueIn($company));
            }
        }

        return $made;
    }

    private function dueIn(Company $company): int
    {
        // Not injected: it keeps the company it was made for.
        $calendar = app(CompanyCalendar::class);
        $today = $calendar->date($calendar->today());
        $made = StatementRepeat::query()->where('next_on', '<', $today->addDay()->toDateString())->orderBy('id')->pluck('id')
            ->map(fn (int $id) => $this->make($id, $today))->filter()->values();

        $sellers = app(Erp::class)->sellers();

        // Whoever set it up, or everyone who sells once they no longer do.
        foreach ($made->groupBy(fn (ErpDocument $d) => $sellers->contains('id', $d->created_by) ? (int) $d->created_by : 0) as $userId => $drafts) {
            $items = array_values($drafts->map(fn (ErpDocument $d) => ['id' => $d->id, 'client' => (string) $d->client?->name, 'title' => $d->title])->all());

            foreach ($userId ? $sellers->where('id', $userId) : $sellers as $user) {
                $user->notify((new StatementsReady($items, $company->slug, $company->name))->locale($user->locale ?? $company->locale));
            }
        }

        return $made->count();
    }

    /**
     * One draft a turn. Days missed while the server was off make only the
     * latest of them.
     */
    private function make(int $id, CarbonImmutable $today): ?ErpDocument
    {
        return DB::transaction(function () use ($id, $today) {
            $repeat = StatementRepeat::query()->lockForUpdate()->find($id);

            if (! $repeat || $repeat->next_on->greaterThan($today)) {
                return null;
            }

            $from = $this->template($repeat);

            if (! $from) {
                $repeat->delete();

                return null;
            }

            $step = $repeat->step;

            while ($repeat->frequency->after($repeat->anchor_on, $step + 1)->lessThanOrEqualTo($today)) {
                $step++;
            }

            $day = $repeat->frequency->after($repeat->anchor_on, $step);
            $next = $repeat->frequency->after($repeat->anchor_on, $step + 1);
            $repeat->fill(['step' => $step + 1, 'next_on' => $next])->save();
            $client = $from->client()->first();
            $draft = null;

            // A client no longer worked for isn't billed.
            if ($client && ! $client->isArchived() && ! ($repeat->ends_on && $day->greaterThan($repeat->ends_on))) {
                $actor = User::query()->find($repeat->created_by) ?? User::query()->find($from->created_by);

                if ($actor) {
                    $draft = app(CopyDocument::class)->handle($from, $actor);
                    [$start, $end] = $repeat->covers?->period($day, $repeat->frequency) ?? [null, null];
                    $draft->forceFill(['repeat_id' => $repeat->id, 'period_from' => $start, 'period_to' => $end])->save();
                }
            }

            if ($repeat->ends_on && $next->greaterThan($repeat->ends_on)) {
                $repeat->delete();
            }

            return $draft;
        });
    }

    /**
     * The latest issued, or the first written while none is.
     */
    private function template(StatementRepeat $repeat): ?ErpDocument
    {
        return $repeat->statements()->where('status', DocumentStatus::Issued->value)->latest('id')->first()
            ?? $repeat->statements()->where('status', '!=', DocumentStatus::Void->value)->oldest('id')->first()
            ?? $repeat->statements()->oldest('id')->first();
    }

    /**
     * Every statement that repeats, the next one first.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $rows = StatementRepeat::query()->orderBy('next_on')->orderBy('id')->get()->map(function (StatementRepeat $repeat) {
            $from = $this->template($repeat);

            return $from ? [
                ...$repeat->present(),
                'id' => $repeat->id,
                'document_id' => $from->id,
                'client' => $from->client?->name,
                'title' => $from->title,
                'total' => $from->total,
                'currency' => $from->currency,
            ] : null;
        });

        return array_values(array_filter($rows->all()));
    }
}
