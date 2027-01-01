<?php

namespace App\Domain\Requests\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\Staff;
use App\Domain\Intake\Support\Questions;
use App\Domain\Requests\Enums\Approval;
use App\Domain\Requests\Enums\RequestStage;
use App\Domain\Requests\Enums\RequestStatus;
use App\Domain\Requests\Models\RequestType;
use App\Domain\Requests\Models\StaffRequest;
use App\Domain\Requests\Notifications\StaffRequestDecided;
use App\Domain\Requests\Notifications\StaffRequestWaiting;
use App\Domain\Requests\Support\RequestAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A request's life: asked for, approved by one person or two in turn, or
 * sent back with why, or cancelled by whoever asked.
 */
class ManageStaffRequest
{
    public function __construct(private RequestAccess $access, private Staff $staff) {}

    /**
     * @param  array<string, mixed>  $data  validated by StaffRequestRules::request()
     */
    public function send(Company $company, User $user, RequestType $type, array $data): StaffRequest
    {
        if (! $type->open) {
            throw ValidationException::withMessages(['request_type_id' => __('requests.errors.closed')]);
        }

        // Someone who left, or the person themself, can't approve it.
        $approver = $type->approver_id !== $user->id && $this->staff->members()->contains('user_id', $type->approver_id) ? $type->approver_id : null;
        $managers = $type->approval === Approval::Person ? collect() : $this->staff->managersOf($user->id)->pluck('id');
        // No need to ask the same person twice.
        $byManager = $managers->isNotEmpty() && ! ($type->approval === Approval::Both && $managers->contains($approver));

        $request = StaffRequest::query()->create([
            'company_id' => $company->id,
            'request_type_id' => $type->id,
            'user_id' => $user->id,
            'name' => $type->name,
            'answers' => Questions::answers($type->questions, $data['answers'] ?? []),
            'note' => $data['note'] ?? null,
            'status' => RequestStatus::Pending,
            'stage' => $byManager ? RequestStage::Manager : RequestStage::Person,
            'approval' => $type->approval,
            'approver_id' => $approver,
            'decisions' => [],
        ]);
        $this->tellDeciders($company, $request, $user);

        return $request;
    }

    public function approve(Company $company, StaffRequest $request, User $decider, ?string $note = null): StaffRequest
    {
        $request = DB::transaction(function () use ($request, $decider, $note) {
            $request = $this->decided($request, $decider, true, $note);
            // The manager's step isn't the last when the kind asks for both.
            $both = $request->stage === RequestStage::Manager && $this->goesOn($request, $decider);
            $request->fill($both ? ['stage' => RequestStage::Person] : ['status' => RequestStatus::Approved, 'closed_at' => now()])->save();

            return $request;
        });

        if ($request->status === RequestStatus::Pending) {
            $this->tellDeciders($company, $request, $request->user);
        } else {
            $this->tellPerson($company, $request, $decider, $note);
        }

        return $request;
    }

    public function reject(Company $company, StaffRequest $request, User $decider, string $note): StaffRequest
    {
        $request = DB::transaction(function () use ($request, $decider, $note) {
            $request = $this->decided($request, $decider, false, $note);
            $request->fill(['status' => RequestStatus::Rejected, 'closed_at' => now()])->save();

            return $request;
        });
        $this->tellPerson($company, $request, $decider, $note);

        return $request;
    }

    public function cancel(StaffRequest $request): StaffRequest
    {
        return DB::transaction(function () use ($request) {
            $request = $this->waiting($request);
            $request->fill(['status' => RequestStatus::Cancelled, 'closed_at' => now()])->save();

            return $request;
        });
    }

    private function goesOn(StaffRequest $request, User $decider): bool
    {
        // Unless whoever decides the next step already said yes.
        return $request->approval === Approval::Both && $request->approver_id !== $decider->id && ! ($request->approver_id === null && $this->access->runs());
    }

    private function decided(StaffRequest $request, User $decider, bool $approved, ?string $note): StaffRequest
    {
        $request = $this->waiting($request);
        $request->decisions = [...$request->decisions, ['user_id' => $decider->id, 'name' => $decider->name, 'approved' => $approved, 'note' => $note, 'at' => now()->toIso8601String()]];

        return $request;
    }

    /**
     * Read again inside the transaction, so two people can't both decide.
     */
    private function waiting(StaffRequest $request): StaffRequest
    {
        $fresh = StaffRequest::query()->lockForUpdate()->findOrFail($request->id);

        if ($fresh->status !== RequestStatus::Pending || $fresh->stage !== $request->stage) {
            throw ValidationException::withMessages(['request' => __('requests.errors.decided')]);
        }

        return $fresh;
    }

    private function tellDeciders(Company $company, StaffRequest $request, User $person): void
    {
        foreach ($this->access->deciders($request) as $decider) {
            $decider->notify((new StaffRequestWaiting($request->name, $person->name, $company->slug))->locale($decider->locale ?? $company->locale));
        }
    }

    private function tellPerson(Company $company, StaffRequest $request, User $decider, ?string $note): void
    {
        if ($request->user_id !== $decider->id) {
            $request->user->notify((new StaffRequestDecided($request->name, $request->status === RequestStatus::Approved, $note, $company->slug))->locale($request->user->locale ?? $company->locale));
        }
    }
}
