<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Notifications\ClientOwes;
use App\Domain\Erp\Queries\ClientAccount;
use App\Domain\Erp\Support\DocumentLinks;
use App\Domain\Erp\Support\Money;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Emails clients about what they are late to pay: by hand, or on its own
 * for a company that turned it on, three times a statement at most.
 */
class RemindClients
{
    /** Days late a statement's first, second and third reminder wait for. */
    public const AFTER = [3, 14, 30];

    /** Days between two emails to the same client, sent on their own. */
    public const APART = 7;

    public function __construct(private CurrentCompany $current) {}

    /**
     * Every company that turned reminders on.
     *
     * @return int how many clients it emailed
     */
    public function handle(): int
    {
        $sent = 0;
        $ids = ErpSettings::withoutGlobalScopes()->whereNotNull('enabled_at')->where('remind_clients', true)->pluck('company_id');

        foreach ($ids as $companyId) {
            $company = Company::query()->whereKey($companyId)->first();

            if ($company) {
                $sent += (int) $this->current->runAs($company, fn () => $this->remindAll($company));
            }
        }

        return $sent;
    }

    /**
     * One client now, whether or not reminders go on their own.
     */
    public function now(Company $company, Client $client, User $actor): void
    {
        $late = app(ClientAccount::class)->late($client)->get();

        if ($late->isEmpty()) {
            throw ValidationException::withMessages(['client' => __('erp.errors.nothing_late')]);
        }

        if (! $client->contact_email) {
            throw ValidationException::withMessages(['client' => __('erp.errors.client_no_email')]);
        }

        if ($late->contains(fn (ErpDocument $d) => $d->reminded_at !== null && $d->reminded_at->isAfter(now()->subDay()))) {
            throw ValidationException::withMessages(['client' => __('erp.errors.reminded_today')]);
        }

        $this->send($company, $client, $late, $actor->email);
        AuditLog::record($actor, 'erp.client_reminded', $client, ['client' => $client->name, 'numbers' => $late->pluck('number')->implode(', ')]);
    }

    private function remindAll(Company $company): int
    {
        // Not injected: they keep the company they were made for.
        $today = app(CompanyCalendar::class)->today();
        $sent = 0;

        foreach (app(ClientAccount::class)->late()->whereNotNull('client_id')->with('client')->get()->groupBy('client_id') as $late) {
            $client = $late[0]->client;
            $recent = $late->contains(fn (ErpDocument $d) => $d->reminded_at !== null && $d->reminded_at->isAfter(now()->subDays(self::APART)));
            $due = $late->contains(fn (ErpDocument $d) => isset(self::AFTER[$d->reminders])
                && $d->due_on !== null && $d->due_on->addDays(self::AFTER[$d->reminders])->toDateString() <= $today->toDateString());

            if ($due && ! $recent && $client?->contact_email && ! $client->isArchived()) {
                $this->send($company, $client, $late, $this->issuer($company, $late));
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * @param  Collection<int, ErpDocument>  $late
     */
    private function send(Company $company, Client $client, Collection $late, ?string $replyTo): void
    {
        $left = fn (ErpDocument $d) => Money::minus($d->total, $d->paid_total);
        $newest = $late->sortByDesc('issued_on')->firstOrFail();

        Notification::route('mail', $client->contact_email)->notify((new ClientOwes(
            $company->name,
            array_values($late->map(fn (ErpDocument $d) => [
                'number' => (string) $d->number,
                'amount' => Money::format($left($d), $d->currency),
                'due' => (string) $d->due_on?->toDateString(),
                'link' => (string) DocumentLinks::client($d),
            ])->all()),
            Money::format(Money::sum($late->map($left)), $newest->currency),
            $replyTo,
        ))->locale($newest->language));

        // Not a change to the documents themselves.
        ErpDocument::query()->whereKey($late->pluck('id'))->toBase()->increment('reminders', 1, ['reminded_at' => now()]);
    }

    /**
     * Whoever issued the newest one gets the answer, while they still work
     * here.
     *
     * @param  Collection<int, ErpDocument>  $late
     */
    private function issuer(Company $company, Collection $late): ?string
    {
        $id = $late->sortByDesc('issued_on')->first()?->issued_by;
        $member = $id === null ? null : Membership::query()->where('company_id', $company->id)->where('user_id', $id)
            ->where('status', MemberStatus::Active)->with('user:id,email')->first();

        return $member?->user->email;
    }
}
