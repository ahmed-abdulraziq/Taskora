<?php

namespace App\Domain\Requests\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\Staff;
use App\Domain\Intake\Support\Questions;
use App\Domain\Requests\Enums\Approval;
use App\Domain\Requests\Models\RequestType;
use Illuminate\Validation\ValidationException;

/**
 * What people can ask for.
 */
class ManageRequestType
{
    /** The ones a company can start with, worded in lang/<locale>/requests.php. */
    private const STARTERS = ['device' => Approval::Both, 'letter' => Approval::Person, 'training' => Approval::Both, 'details' => Approval::Person];

    public function __construct(private Staff $staff) {}

    /**
     * @param  array<string, mixed>  $data  validated by StaffRequestRules::type()
     */
    public function create(Company $company, array $data): RequestType
    {
        if (RequestType::query()->count() >= RequestType::MAX) {
            throw ValidationException::withMessages(['name' => __('requests.errors.too_many', ['max' => RequestType::MAX])]);
        }

        return RequestType::query()->create([...$this->checked($data), 'company_id' => $company->id]);
    }

    /**
     * Requests already sent keep the questions and the approver they had.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(RequestType $type, array $data): RequestType
    {
        $type->fill($this->checked($data))->save();

        return $type;
    }

    public function delete(RequestType $type): void
    {
        $type->delete();
    }

    /**
     * A few common ones, for a company that has none yet, in the language
     * of whoever asks for them.
     */
    public function start(Company $company): void
    {
        if (RequestType::query()->exists()) {
            return;
        }

        foreach (self::STARTERS as $key => $approval) {
            $words = trans("requests.starters.{$key}");
            $this->create($company, [
                'name' => $words['name'],
                'approval' => $approval->value,
                'questions' => array_map(fn (string $label) => ['label' => $label, 'type' => 'text', 'required' => true], $words['questions']),
                'open' => true,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function checked(array $data): array
    {
        $approval = Approval::from((string) $data['approval']);
        $approver = $approval === Approval::Manager ? null : ($data['approver_id'] ?? null);

        if ($approver !== null && ! $this->staff->members()->contains('user_id', (int) $approver)) {
            throw ValidationException::withMessages(['approver_id' => __('requests.errors.approver')]);
        }

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'approval' => $approval,
            'approver_id' => $approver,
            'questions' => Questions::clean($data['questions'] ?? []),
            'open' => (bool) ($data['open'] ?? true),
        ];
    }
}
