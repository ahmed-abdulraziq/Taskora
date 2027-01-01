<?php

namespace App\Domain\Market\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Support\PrivateUploads;
use App\Domain\Market\Enums\AgreementStatus;
use App\Domain\Market\Enums\MarketSide;
use App\Domain\Market\Enums\OfferStatus;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Models\MarketMessage;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Support\Market;
use App\Domain\Market\Support\MarketMail;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A freelancer's offer, and what the two sides say about it. Runs inside
 * the project's company.
 */
class ManageOffer
{
    /** Messages closer than this to the last one send no email. */
    private const QUIET_MINUTES = 15;

    public function __construct(private Market $market, private MarketMail $mail, private PrivateUploads $uploads) {}

    /**
     * Sends an offer, changes the one they sent, or sends again one they
     * took back.
     *
     * @param  array{amount: string|int|float, days: int|string, message: string}  $data
     */
    public function send(Company $company, MarketProject $project, User $user, array $data): MarketOffer
    {
        [$offer, $new] = DB::transaction(function () use ($company, $project, $user, $data) {
            $project = MarketProject::query()->lockForUpdate()->findOrFail($project->id);
            $offer = $project->offers()->where('user_id', $user->id)->first();
            $why = $this->market->whyNot($user, $project, FreelancerProfile::query()->firstWhere('user_id', $user->id), $offer);

            if ($why !== null) {
                throw ValidationException::withMessages(['offer' => __('market.blocked.'.$why)]);
            }

            $new = $offer?->status !== OfferStatus::Sent;
            $offer ??= new MarketOffer(['company_id' => $company->id, 'market_project_id' => $project->id, 'user_id' => $user->id]);
            $offer->fill(['amount' => $data['amount'], 'days' => (int) $data['days'], 'message' => trim($data['message']), 'status' => OfferStatus::Sent])->save();

            return [$offer, $new];
        });

        if ($new) {
            $this->mail->company($company, $offer, 'offer', $offer->message);
        }

        return $offer;
    }

    public function withdraw(MarketOffer $offer): void
    {
        $this->assertSent($offer);
        $offer->fill(['status' => OfferStatus::Withdrawn])->save();
    }

    public function decline(Company $company, MarketOffer $offer): void
    {
        $this->assertSent($offer);
        $offer->fill(['status' => OfferStatus::Declined])->save();
        $this->mail->freelancer($company, $offer, 'declined');
    }

    public function message(Company $company, MarketOffer $offer, User $author, MarketSide $side, ?string $body, ?UploadedFile $upload): MarketMessage
    {
        if (! $this->canTalk($offer)) {
            throw ValidationException::withMessages(['body' => __('market.errors.no_talk')]);
        }

        $last = $offer->messages()->latest('id')->first();
        $file = $upload ? $this->store($company, $upload) : [];

        try {
            $message = $offer->messages()->create(['company_id' => $company->id, 'user_id' => $author->id, 'side' => $side, 'body' => $body === null ? null : trim($body), ...$file]);
        } catch (Throwable $e) {
            $this->uploads->forget($file['file_disk'] ?? null, $file['file_path'] ?? null);

            throw $e;
        }

        // One email for a few messages in a row.
        if (! $last || $last->side !== $side || $last->created_at?->lt(now()->subMinutes(self::QUIET_MINUTES))) {
            $side === MarketSide::Company
                ? $this->mail->freelancer($company, $offer, 'message', $body)
                : $this->mail->company($company, $offer, 'message', $body);
        }

        return $message;
    }

    /**
     * While there's something to talk about: an offer that stands, or an
     * agreement, until a while after it ends.
     */
    public function canTalk(MarketOffer $offer): bool
    {
        $agreement = $offer->agreement;

        if (! $agreement || $agreement->status === AgreementStatus::Proposed) {
            return in_array($offer->status, [OfferStatus::Sent, OfferStatus::Accepted], true);
        }

        $ended = $agreement->completed_at ?? $agreement->cancelled_at;

        return $ended === null || $ended->gt(now()->subDays(60));
    }

    /**
     * @return array<string, mixed>
     */
    public function store(Company $company, UploadedFile $upload): array
    {
        return collect($this->uploads->store($company->id, $upload, 'market', 'file'))->mapWithKeys(fn ($value, $key) => ['file_'.$key => $value])->all();
    }

    private function assertSent(MarketOffer $offer): void
    {
        if ($offer->status !== OfferStatus::Sent) {
            throw ValidationException::withMessages(['offer' => __('market.errors.offer_settled')]);
        }
    }
}
