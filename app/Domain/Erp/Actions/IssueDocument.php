<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Notifications\DocumentForClient;
use App\Domain\Erp\Support\DocumentLinks;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\StockLedger;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Makes a draft final: gives it the next number of its kind, keeps both
 * sides' details as they are today, and makes the client's link. From
 * here on it's never edited or deleted.
 */
class IssueDocument
{
    public function __construct(private Erp $erp, private CompanyCalendar $calendar, private SaveDocument $save, private StockLedger $stock) {}

    /**
     * @param  string|null  $email  also send the client the link here
     */
    public function handle(Company $company, ErpDocument $document, User $actor, ?string $email = null): ErpDocument
    {
        $document = DB::transaction(function () use ($company, $document, $actor) {
            // Numbers are handed out one at a time, so none is skipped or
            // given twice.
            $settings = ErpSettings::query()->where('company_id', $company->id)->lockForUpdate()->firstOrFail();
            $document = ErpDocument::query()->lockForUpdate()->findOrFail($document->id);

            if (! $document->isDraft()) {
                throw ValidationException::withMessages(['document' => __('erp.errors.already_issued')]);
            }

            $client = $document->client_id ? Client::query()->find($document->client_id) : null;

            if (! $client) {
                throw ValidationException::withMessages(['client_id' => __('erp.errors.client_required')]);
            }

            if (! $document->lines()->exists()) {
                throw ValidationException::withMessages(['lines' => __('erp.errors.lines_required')]);
            }

            $issuedOn = $document->issued_on ?? CarbonImmutable::parse($this->calendar->today()->toDateString());

            if ($issuedOn->toDateString() > $this->calendar->today()->toDateString()) {
                throw ValidationException::withMessages(['issued_on' => __('erp.errors.future_date')]);
            }

            $this->erp->assertPeriodOpen($issuedOn, 'issued_on');
            $dueOn = $document->due_on ?? $issuedOn->addDays($document->isQuote()
                ? $settings->quote_valid_days
                : ($client->payment_days ?? $settings->payment_days));

            if ($dueOn->toDateString() < $issuedOn->toDateString()) {
                throw ValidationException::withMessages(['due_on' => __('erp.errors.due_before_issue')]);
            }

            $this->save->retotal($document);
            $sequence = (int) ErpDocument::query()->where('company_id', $company->id)->where('type', $document->type->value)->max('sequence') + 1;
            $token = Str::random(48);

            $document->forceFill([
                'status' => DocumentStatus::Issued,
                'sequence' => $sequence,
                'number' => $document->type->prefix().'-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT),
                'issued_on' => $issuedOn,
                'due_on' => $dueOn,
                'issued_at' => now(),
                'issued_by' => $actor->id,
                'seller' => [
                    'name' => $company->name,
                    'tax_registered' => $settings->tax_registered,
                    'legal' => $settings->legal,
                ],
                'buyer' => [
                    'name' => $client->name,
                    'contact_name' => $client->contact_name,
                    'contact_email' => $client->contact_email,
                    'legal' => $client->legal,
                ],
                'token' => $token,
                'token_hash' => hash('sha256', $token),
            ])->save();

            $this->stock->sell($document, $issuedOn->toDateString(), $actor);

            AuditLog::record($actor, 'erp.document_issued', $document, [
                'number' => $document->number, 'client' => $client->name, 'total' => $document->total, 'currency' => $document->currency,
            ]);

            return $document;
        });

        if ($email !== null) {
            $this->send($company, $document, $actor, $email);
        }

        return $document;
    }

    /**
     * Emails the client the document's link.
     */
    public function send(Company $company, ErpDocument $document, User $actor, string $email): void
    {
        $link = DocumentLinks::client($document);

        if ($link === null) {
            throw ValidationException::withMessages(['email' => __('erp.errors.not_issued')]);
        }

        Notification::route('mail', $email)
            ->notify((new DocumentForClient($document, $company->name, $actor, $link))->locale($document->language));
        AuditLog::record($actor, 'erp.document_sent', $document, ['number' => $document->number, 'email' => $email]);
    }
}
