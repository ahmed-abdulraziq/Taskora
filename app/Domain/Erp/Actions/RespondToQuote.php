<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\LeadStage;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Notifications\QuoteAnswered;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The client's answer to a quote, from its link: who answered, when and
 * from where. It's given once.
 */
class RespondToQuote
{
    public function __construct(private CurrentCompany $current, private CompanyCalendar $calendar, private ManageLead $leads) {}

    public function handle(Company $company, ErpDocument $quote, bool $accept, string $name, ?string $note, ?string $ip): ErpDocument
    {
        return $this->current->runAs($company, function () use ($company, $quote, $accept, $name, $note, $ip) {
            $quote = DB::transaction(function () use ($quote, $accept, $name, $note, $ip) {
                $quote = ErpDocument::query()->lockForUpdate()->findOrFail($quote->id);

                if (! $quote->isQuote() || $quote->status !== DocumentStatus::Issued) {
                    throw ValidationException::withMessages(['answer' => __('erp.errors.already_answered')]);
                }

                if ($quote->due_on && $quote->due_on->toDateString() < $this->calendar->today()->toDateString()) {
                    throw ValidationException::withMessages(['answer' => __('erp.errors.quote_expired')]);
                }

                $quote->forceFill([
                    'status' => $accept ? DocumentStatus::Accepted : DocumentStatus::Rejected,
                    'responded_at' => now(),
                    'response_name' => $name,
                    'response_note' => $note,
                    'response_ip' => $ip,
                ])->save();

                if ($accept && $quote->lead_id && $lead = Lead::query()->find($quote->lead_id)) {
                    $this->leads->move($lead, LeadStage::Won, null);
                }

                return $quote;
            });

            User::query()->whereKey(array_unique(array_filter([$quote->issued_by, $quote->created_by])))->get()
                ->filter(fn (User $user) => $company->activeMembershipFor($user) !== null)
                ->each(fn (User $user) => $user->notify((new QuoteAnswered($quote, $company->slug))->locale($user->locale ?? $company->locale)));

            return $quote;
        });
    }
}
