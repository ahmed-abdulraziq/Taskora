<?php

namespace App\Http\Requests\Requests;

use App\Domain\Intake\Support\Questions;
use App\Domain\Requests\Enums\Approval;
use App\Domain\Requests\Enums\RequestStatus;
use App\Domain\Requests\Models\RequestType;
use Illuminate\Validation\Rule;

/**
 * What a request and its kind can hold, for the web app and the API.
 */
class StaffRequestRules
{
    /**
     * @return array<string, mixed>
     */
    public static function type(int $companyId, ?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('request_types', 'name')->where('company_id', $companyId)->ignore($ignoreId)],
            'description' => ['nullable', 'string', 'max:500'],
            'approval' => ['required', Rule::enum(Approval::class)],
            'approver_id' => ['nullable', 'integer'],
            'open' => ['nullable', 'boolean'],
            ...Questions::rules(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function request(RequestType $type): array
    {
        return ['note' => ['nullable', 'string', 'max:2000'], ...Questions::answerRules($type->questions)];
    }

    /**
     * @return array<string, mixed>
     */
    public static function filter(): array
    {
        return [
            'view' => ['nullable', Rule::in(['mine', 'review', 'all'])],
            'status' => ['nullable', Rule::enum(RequestStatus::class)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function note(bool $required): array
    {
        return ['note' => [$required ? 'required' : 'nullable', 'string', 'max:500']];
    }
}
