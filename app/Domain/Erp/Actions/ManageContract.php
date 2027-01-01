<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Enums\ContractKind;
use App\Domain\Erp\Enums\PayrollScheme;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\EmployeeFile;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\People;
use App\Domain\Files\Support\PrivateUploads;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * People's contracts, one after another: a raise or a renewal begins a new
 * one and closes the one before it. Months already approved are closed to
 * all of them.
 */
class ManageContract
{
    /** What can still change once a payslip was approved on a contract. */
    private const LATER = ['kind', 'job_title', 'ends_on', 'probation_ends_on', 'note'];

    public function __construct(private Erp $erp, private People $people, private PrivateUploads $uploads) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, User $actor, Membership $person, array $data): Contract
    {
        return DB::transaction(function () use ($company, $actor, $person, $data) {
            $this->people->lock($company->id, $person->user_id);
            $contract = new Contract([
                'company_id' => $company->id,
                'user_id' => $person->user_id,
                'person_name' => $person->user->name,
                'currency' => $this->erp->settings($company)->currency,
                'created_by' => $actor->id,
                ...$this->clean($data),
            ]);
            $this->assertAfterApproved($person->user_id, $contract->starts_on, 'starts_on');
            $before = Contract::query()->where('user_id', $person->user_id)->where('starts_on', '<', $contract->starts_on->toDateString())->orderByDesc('starts_on')->first();

            // The one still running ends the day before this one begins.
            if ($before?->covers($contract->starts_on->toDateString())) {
                $this->assertNotSettled($before);
                $before->forceFill(['ends_on' => $contract->starts_on->subDay()->toDateString()])->save();
            }

            $this->assertFree($contract);
            $contract->save();
            AuditLog::record($actor, 'erp.contract_saved', $contract, $this->details($contract));

            return $contract;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Contract $contract, User $actor, array $data): Contract
    {
        return DB::transaction(function () use ($contract, $actor, $data) {
            $contract = $this->locked($contract);
            $data = $this->clean($data);
            $approved = $contract->user_id === null ? null : $this->approvedTo($contract->user_id);

            if ($this->isUsed($contract)) {
                $contract->fill(array_diff_key($data, array_flip(self::LATER)));

                if ($contract->isDirty()) {
                    throw ValidationException::withMessages(['contract' => __('erp.errors.contract_used')]);
                }
            }

            $contract->fill($data);

            if ($contract->isDirty('starts_on') && $contract->user_id !== null) {
                $this->assertAfterApproved($contract->user_id, $contract->starts_on, 'starts_on');
            }

            if ($contract->isDirty('ends_on')) {
                $this->assertEndsAfter($contract, $contract->ends_on, $approved);
                $contract->forceFill(['end_reminded_at' => null, 'ended_at' => null, 'end_reason' => null]);
            }

            if ($contract->isDirty('probation_ends_on')) {
                $contract->forceFill(['probation_reminded_at' => null]);
            }

            $this->assertFree($contract);
            $contract->save();
            AuditLog::record($actor, 'erp.contract_saved', $contract, $this->details($contract));

            return $contract;
        });
    }

    /**
     * The person leaves: their last payslip covers up to this day.
     */
    public function end(Contract $contract, User $actor, string $day, ?string $reason): Contract
    {
        return DB::transaction(function () use ($contract, $actor, $day, $reason) {
            $contract = $this->locked($contract);
            $end = CarbonImmutable::parse($day, 'UTC');

            if ($end->lessThan($contract->starts_on->toDateString())) {
                throw ValidationException::withMessages(['ends_on' => __('erp.errors.contract_ends_first')]);
            }

            $this->assertEndsAfter($contract, $end, $contract->user_id === null ? null : $this->approvedTo($contract->user_id));
            $contract->forceFill(['ends_on' => $day, 'ended_at' => now(), 'end_reason' => $reason]);
            $this->assertFree($contract);
            $contract->save();
            AuditLog::record($actor, 'erp.contract_ended', $contract, [...$this->details($contract), 'to' => $day]);

            return $contract;
        });
    }

    public function delete(Contract $contract, User $actor): void
    {
        DB::transaction(function () use ($contract, $actor) {
            $contract = $this->locked($contract);

            if ($this->isUsed($contract)) {
                throw ValidationException::withMessages(['contract' => __('erp.errors.contract_used')]);
            }

            $contract->delete();
            AuditLog::record($actor, 'erp.contract_removed', null, $this->details($contract));
        });
        $this->uploads->forget($contract->file_disk, $contract->file_path);
    }

    public function attach(Contract $contract, User $actor, UploadedFile $upload): Contract
    {
        $old = [$contract->file_disk, $contract->file_path];

        foreach ($this->uploads->store($contract->company_id, $upload, 'erp/contracts', 'file') as $key => $value) {
            $contract->setAttribute('file_'.$key, $value);
        }

        $contract->save();
        $this->uploads->forget(...$old);
        AuditLog::record($actor, 'erp.contract_saved', $contract, $this->details($contract));

        return $contract;
    }

    public function detach(Contract $contract, User $actor): void
    {
        $old = [$contract->file_disk, $contract->file_path];
        $contract->forceFill(['file_disk' => null, 'file_path' => null, 'file_name' => null, 'file_mime' => null, 'file_size' => null])->save();
        $this->uploads->forget(...$old);
        AuditLog::record($actor, 'erp.contract_saved', $contract, $this->details($contract));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveFile(Company $company, User $actor, int $personId, array $data): EmployeeFile
    {
        $file = EmployeeFile::query()->firstOrNew(['company_id' => $company->id, 'user_id' => $personId]);
        $file->fill([
            'id_number' => $data['id_number'] ?? null,
            'id_expires_on' => $data['id_expires_on'] ?? null,
            'bank_name' => $data['bank_name'] ?? null,
            'iban' => isset($data['iban']) ? self::plainIban($data['iban']) : null,
        ]);

        if ($file->isDirty('id_expires_on')) {
            $file->forceFill(['id_reminded_at' => null]);
        }

        $file->save();
        AuditLog::record($actor, 'erp.employee_file_saved', $file, ['user_id' => $personId]);

        return $file;
    }

    /** Without the spaces people group it in. */
    public static function plainIban(string $iban): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $iban));
    }

    /** An IBAN whose check digits add up. */
    public static function isIban(string $iban): bool
    {
        $iban = self::plainIban($iban);

        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            return false;
        }

        $left = 0;

        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $char) {
            $value = ctype_digit($char) ? $char : (string) (ord($char) - 55);
            $left = (int) ($left.$value) % 97;
        }

        return $left === 1;
    }

    /**
     * Whether an approved payslip was worked out on it.
     */
    public function isUsed(Contract $contract): bool
    {
        $approved = $contract->user_id === null ? $contract->starts_on : $this->approvedTo($contract->user_id);

        return $approved !== null && $contract->starts_on->lessThanOrEqualTo($approved);
    }

    /**
     * The last day of the last month whose payslip for them is approved.
     */
    public function approvedTo(int $userId): ?CarbonImmutable
    {
        return Payroll::query()->where('status', '!=', PayrollStatus::Draft)
            ->whereHas('payslips', fn ($q) => $q->where('user_id', $userId))
            ->orderByDesc('month')->first()?->lastDay();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        $country = $this->erp->settings()->payroll_country;
        $insurance = isset($data['insurance']) ? PayrollScheme::from($data['insurance']) : null;

        if ($insurance && ! in_array($insurance, PayrollScheme::insurances($country), true)) {
            throw ValidationException::withMessages(['insurance' => __('erp.errors.unknown_target')]);
        }

        if ($data['kind'] === ContractKind::Fixed->value && empty($data['ends_on'])) {
            throw ValidationException::withMessages(['ends_on' => __('erp.errors.contract_needs_end')]);
        }

        return [
            'kind' => $data['kind'],
            'job_title' => $data['job_title'] ?? null,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
            'probation_ends_on' => $data['probation_ends_on'] ?? null,
            ...array_map(fn (string $part) => Money::round($data[$part] ?? 0), array_combine(Contract::PARTS, Contract::PARTS)),
            'insurance' => $insurance,
            'insurance_wage' => $insurance && isset($data['insurance_wage']) ? Money::round($data['insurance_wage']) : null,
            // Only Egypt taxes salaries, of the two.
            'taxed' => $country === 'EG' && ($data['taxed'] ?? false),
            'note' => $data['note'] ?? null,
        ];
    }

    private function assertFree(Contract $contract): void
    {
        $clash = Contract::query()->where('user_id', $contract->user_id)
            ->when($contract->exists, fn ($q) => $q->whereKeyNot($contract->id))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $contract->starts_on->toDateString()))
            ->when($contract->ends_on, fn ($q, $end) => $q->where('starts_on', '<', $end->addDay()->toDateString()))
            ->exists();

        if ($contract->user_id !== null && $clash) {
            throw ValidationException::withMessages(['starts_on' => __('erp.errors.contract_clash')]);
        }
    }

    private function assertAfterApproved(int $userId, CarbonImmutable $day, string $field): void
    {
        $approved = $this->approvedTo($userId);

        if ($approved && $day->lessThanOrEqualTo($approved)) {
            throw ValidationException::withMessages([$field => __('erp.errors.contract_month_done', ['date' => $approved->toDateString()])]);
        }
    }

    /**
     * An end moved into an approved month would leave days paid with no
     * contract. Its old end, if it was already there, may stay.
     */
    private function assertEndsAfter(Contract $contract, ?CarbonImmutable $end, ?CarbonImmutable $approved): void
    {
        $was = $contract->getOriginal('ends_on');

        if ($approved === null || $contract->starts_on->greaterThan($approved)) {
            return;
        }

        if (($end && $end->lessThan($approved)) || ($was instanceof CarbonImmutable && $was->lessThan($approved))) {
            throw ValidationException::withMessages(['ends_on' => __('erp.errors.contract_month_done', ['date' => $approved->toDateString()])]);
        }
    }

    /**
     * What someone was paid when they left stands on the contract.
     */
    private function assertNotSettled(Contract $contract): void
    {
        if (Settlement::query()->where('contract_id', $contract->id)->where('status', '!=', PayrollStatus::Draft)->exists()) {
            throw ValidationException::withMessages(['contract' => __('erp.errors.contract_settled')]);
        }
    }

    private function locked(Contract $contract): Contract
    {
        if ($contract->user_id !== null) {
            $this->people->lock($contract->company_id, $contract->user_id);
        }

        $contract = Contract::query()->lockForUpdate()->findOrFail($contract->id);
        $this->assertNotSettled($contract);

        return $contract;
    }

    /**
     * No amounts: Admins read the audit log, and don't see salaries.
     *
     * @return array<string, mixed>
     */
    private function details(Contract $contract): array
    {
        return ['name' => $contract->person_name, 'from' => $contract->starts_on->toDateString()];
    }
}
