<?php

namespace App\Domain\Market\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Erp\Actions\ManageExpense;
use App\Domain\Erp\Enums\ExpenseCategory;
use App\Domain\Erp\Support\Erp;
use App\Domain\Files\Support\PrivateUploads;
use App\Domain\Market\Enums\AgreementStatus;
use App\Domain\Market\Enums\MarketSide;
use App\Domain\Market\Enums\OfferStatus;
use App\Domain\Market\Enums\ProjectState;
use App\Domain\Market\Models\MarketAgreement;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Models\MarketReview;
use App\Domain\Market\Support\Market;
use App\Domain\Market\Support\MarketMail;
use App\Domain\Market\Support\ProjectSeat;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Actions\CreateTask;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * An agreement's life: the company writes its terms, the freelancer
 * agrees and gets to work in one project, hands the work over, the
 * company accepts it or asks for changes, both say the money arrived, and
 * each rates the other. Runs inside the company.
 */
class ManageAgreement
{
    public function __construct(
        private Market $market,
        private MarketMail $mail,
        private ManageOffer $offers,
        private PrivateUploads $uploads,
        private ProjectSeat $seat,
        private ProjectAccess $projects,
        private UsageLimits $limits,
        private CreateProject $createProject,
        private CreateTask $createTask,
        private Erp $erp,
        private ManageExpense $expenses,
    ) {}

    /**
     * Picks the offer and sends its freelancer the terms, or changes them
     * before they agree.
     *
     * @param  array{amount: string|int|float, deliverables: string, due_on: string, project_id?: int|string|null}  $data
     */
    public function propose(Company $company, MarketOffer $offer, User $actor, array $data): MarketAgreement
    {
        $projectId = isset($data['project_id']) ? (int) $data['project_id'] : null;

        if ($projectId === null) {
            $this->limits->ensureCanAddProject($company);
        } else {
            $project = Project::query()->find($projectId);

            if (! $project || $project->isArchived() || ! $this->projects->canManage($actor, $project)) {
                throw ValidationException::withMessages(['project_id' => __('market.errors.unknown_project')]);
            }
        }

        $agreement = DB::transaction(function () use ($company, $offer, $actor, $data, $projectId) {
            $project = MarketProject::query()->lockForUpdate()->findOrFail($offer->market_project_id);
            $offer = MarketOffer::query()->with('agreement')->findOrFail($offer->id);
            $agreement = $offer->agreement;

            if ($agreement?->status !== AgreementStatus::Proposed) {
                if ($project->status === ProjectState::Awarded) {
                    throw ValidationException::withMessages(['offer' => __('market.errors.awarded')]);
                }

                if ($offer->status !== OfferStatus::Sent) {
                    throw ValidationException::withMessages(['offer' => __('market.errors.offer_settled')]);
                }

                $agreement = new MarketAgreement([
                    'company_id' => $company->id, 'market_project_id' => $project->id, 'market_offer_id' => $offer->id, 'user_id' => $offer->user_id,
                    'currency' => $project->currency, 'status' => AgreementStatus::Proposed, 'revision' => 0, 'created_by' => $actor->id,
                ]);
                $offer->fill(['status' => OfferStatus::Accepted])->save();
                $project->fill(['status' => ProjectState::Awarded])->save();
            }

            $agreement->fill([
                'amount' => $data['amount'], 'deliverables' => trim($data['deliverables']), 'due_on' => $data['due_on'], 'project_id' => $projectId,
                'revision' => $agreement->revision + 1,
            ])->save();

            return $agreement;
        });

        $this->mail->freelancer($company, $offer, $agreement->revision === 1 ? 'proposed' : 'changed');

        return $agreement;
    }

    /**
     * The freelancer agrees to the terms they saw: the work starts, with
     * a task of its own in the project.
     */
    public function accept(Company $company, MarketOffer $offer, int $revision): MarketAgreement
    {
        $agreement = DB::transaction(function () use ($company, $offer, $revision) {
            $agreement = $this->locked($offer, AgreementStatus::Proposed);

            if ($agreement->revision !== $revision) {
                throw ValidationException::withMessages(['agreement' => __('market.errors.terms_changed')]);
            }

            $lead = $this->lead($company, $agreement);
            $project = ($agreement->project_id ? Project::query()->find($agreement->project_id) : null) ?? $this->createProject->handle($company, $lead, [
                'name' => Str::limit($offer->project->title, 97, '…'), 'key' => $this->key($company), 'due_on' => $agreement->due_on->toDateString(), 'starts_on' => null,
            ]);
            $agreement->fill(['status' => AgreementStatus::Active, 'started_at' => now(), 'project_id' => $project->id])->save();
            $this->seat->give($company, $agreement, $project);
            $this->createTask->handle($project, $lead, [
                'title' => Str::limit($offer->project->title, 200, '…'), 'description' => $agreement->deliverables,
                'due_on' => $agreement->due_on->toDateString(), 'assignee_ids' => [$agreement->user_id],
            ]);
            AuditLog::record($offer->user_id, 'market.started', $agreement, $this->details($agreement, $offer));

            return $agreement;
        });

        $this->mail->company($company, $offer, 'accepted');

        $others = MarketOffer::query()->where('market_project_id', $offer->market_project_id)->whereKeyNot($offer->id)
            ->where('status', OfferStatus::Sent)->with(['user', 'project'])->get();

        foreach ($others as $other) {
            $this->mail->freelancer($company, $other, 'awarded');
        }

        return $agreement;
    }

    /**
     * Either side ends it. Before the work starts the offer stands again;
     * after, the freelancer leaves the project at once.
     */
    public function cancel(Company $company, MarketOffer $offer, User $actor, MarketSide $side, string $reason): void
    {
        DB::transaction(function () use ($offer, $actor, $side, $reason) {
            $agreement = $this->locked($offer, AgreementStatus::Proposed, AgreementStatus::Active, AgreementStatus::Delivered);
            $started = $agreement->started_at !== null;
            $agreement->fill(['status' => AgreementStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_side' => $side, 'cancel_reason' => trim($reason)])->save();
            $offer->fill(['status' => match (true) {
                ! $started => OfferStatus::Sent,
                $side === MarketSide::Freelancer => OfferStatus::Withdrawn,
                default => OfferStatus::Declined,
            }])->save();
            // Before the work it goes back to taking offers; after, the
            // company decides.
            MarketProject::query()->whereKey($offer->market_project_id)->update(['status' => $started ? ProjectState::Closed : ProjectState::Open]);

            if ($started) {
                $this->seat->take($agreement);
                AuditLog::record($actor, 'market.cancelled', $agreement, $this->details($agreement, $offer));
            }
        });

        $side === MarketSide::Company
            ? $this->mail->freelancer($company, $offer, 'cancelled', $reason)
            : $this->mail->company($company, $offer, 'cancelled', $reason);
    }

    public function deliver(Company $company, MarketOffer $offer, string $note, ?UploadedFile $upload): void
    {
        $file = $upload ? $this->offers->store($company, $upload) : [];

        try {
            DB::transaction(function () use ($offer, $note, $file) {
                $agreement = $this->locked($offer, AgreementStatus::Active);
                $agreement->deliveries()->create(['company_id' => $agreement->company_id, 'note' => trim($note), ...$file]);
                $agreement->fill(['status' => AgreementStatus::Delivered])->save();
            });
        } catch (Throwable $e) {
            $this->uploads->forget($file['file_disk'] ?? null, $file['file_path'] ?? null);

            throw $e;
        }

        $this->mail->company($company, $offer, 'delivered', $note);
    }

    /**
     * Accepts the work, which ends it, or sends it back with what to
     * change.
     */
    public function respond(Company $company, MarketOffer $offer, User $actor, bool $accepted, ?string $note): void
    {
        DB::transaction(function () use ($offer, $actor, $accepted, $note) {
            $agreement = $this->locked($offer, AgreementStatus::Delivered);
            $agreement->deliveries()->latest('id')->firstOrFail()
                ->fill(['response' => $accepted ? 'accepted' : 'changes', 'response_note' => $note, 'responded_at' => now()])->save();
            $agreement->fill($accepted ? ['status' => AgreementStatus::Completed, 'completed_at' => now()] : ['status' => AgreementStatus::Active])->save();

            if ($accepted) {
                $this->seat->take($agreement);
                AuditLog::record($actor, 'market.completed', $agreement, $this->details($agreement, $offer));
            }
        });

        $this->mail->freelancer($company, $offer, $accepted ? 'completed' : 'changes', $note);
    }

    /**
     * One side says the money moved. Once both did, it's an expense of
     * the project, when the company keeps its expenses here.
     */
    public function confirmPayment(Company $company, MarketOffer $offer, User $actor, MarketSide $side): void
    {
        $agreement = DB::transaction(function () use ($offer, $actor, $side) {
            $agreement = $this->locked($offer, AgreementStatus::Active, AgreementStatus::Delivered, AgreementStatus::Completed);
            $field = $side === MarketSide::Company ? 'paid_at' : 'received_at';

            if ($agreement->getAttribute($field) !== null) {
                throw ValidationException::withMessages(['payment' => __('market.errors.payment_confirmed')]);
            }

            $agreement->fill([$field => now(), ...($side === MarketSide::Company ? ['paid_by' => $actor->id] : [])])->save();
            AuditLog::record($actor, 'market.'.($side === MarketSide::Company ? 'paid' : 'received'), $agreement, $this->details($agreement, $offer));

            return $agreement;
        });

        $side === MarketSide::Company ? $this->mail->freelancer($company, $offer, 'paid') : $this->mail->company($company, $offer, 'received');

        if ($agreement->paid_at && $agreement->received_at) {
            $this->addExpense($company, $agreement, $offer);
        }
    }

    public function review(Company $company, MarketOffer $offer, User $actor, MarketSide $side, int $rating, ?string $body): void
    {
        $both = DB::transaction(function () use ($offer, $actor, $side, $rating, $body) {
            $agreement = $this->locked($offer, AgreementStatus::Completed);
            $until = $agreement->completed_at?->addDays(Market::REVIEW_DAYS);

            if (! $until || $until->isPast() || $agreement->reviews()->where('side', $side)->exists()) {
                throw ValidationException::withMessages(['rating' => __('market.errors.no_review')]);
            }

            $agreement->reviews()->create([
                'company_id' => $agreement->company_id, 'freelancer_id' => $agreement->user_id, 'author_id' => $actor->id,
                'side' => $side, 'rating' => $rating, 'body' => $body === null ? null : trim($body), 'shown_at' => $until,
            ]);

            $both = $agreement->reviews()->count() === 2;

            if ($both) {
                MarketReview::query()->where('market_agreement_id', $agreement->id)->update(['shown_at' => now()]);
            }

            return $both;
        });

        $side === MarketSide::Company
            ? $this->mail->freelancer($company, $offer, $both ? 'reviews' : 'reviewed')
            : $this->mail->company($company, $offer, $both ? 'reviews' : 'reviewed');
    }

    /**
     * The offer's agreement, held until the change is saved, when it's at
     * one of these steps.
     */
    private function locked(MarketOffer $offer, AgreementStatus ...$at): MarketAgreement
    {
        $agreement = MarketAgreement::query()->where('market_offer_id', $offer->id)->latest('id')->lockForUpdate()->first();

        if (! $agreement || ! in_array($agreement->status, $at, true)) {
            throw ValidationException::withMessages(['agreement' => __('market.errors.agreement_step')]);
        }

        return $agreement;
    }

    /**
     * Who runs the project on the company's side.
     */
    private function lead(Company $company, MarketAgreement $agreement): User
    {
        $people = $this->market->people($company);

        return $people->firstWhere('id', $agreement->created_by) ?? $people->firstOrFail();
    }

    /**
     * A short name for the project's tasks: FR1, FR2…
     */
    private function key(Company $company): string
    {
        $taken = Project::query()->where('company_id', $company->id)->where('key', 'like', 'FR%')->pluck('key')->flip();

        for ($n = 1; $taken->has('FR'.$n); $n++);

        return 'FR'.$n;
    }

    /**
     * Waits for approval like any expense. A closed month or a payer who
     * left leaves it for the company to add by hand.
     */
    private function addExpense(Company $company, MarketAgreement $agreement, MarketOffer $offer): void
    {
        $payer = $agreement->paid_by ? User::query()->find($agreement->paid_by) : null;

        if (! $payer || ! $this->erp->enabled($company) || $this->erp->settings($company)->currency !== $agreement->currency) {
            return;
        }

        try {
            $expense = $this->expenses->create($company, $payer, [
                'project_id' => $agreement->project_id, 'category' => ExpenseCategory::Subcontractor->value,
                'vendor' => Str::limit($offer->user->name, 97, '…'), 'description' => $offer->project->title, 'amount' => $agreement->amount,
                'spent_on' => ($agreement->paid_at ?? now())->toDateString(), 'reimbursable' => false,
            ]);
            $agreement->fill(['expense_id' => $expense->id])->save();
        } catch (ValidationException) {
            return;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function details(MarketAgreement $agreement, MarketOffer $offer): array
    {
        return ['name' => $offer->project->title, 'person' => $offer->user->name, 'amount' => $agreement->amount, 'currency' => $agreement->currency];
    }
}
