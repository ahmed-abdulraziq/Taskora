<?php

namespace App\Http\Requests\Hiring;

use App\Domain\Hiring\Enums\HiringStage;
use App\Domain\Hiring\Enums\JobKind;
use App\Domain\Hiring\Enums\JobPlace;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Hiring\Support\Hiring;
use App\Domain\Intake\Support\Questions;
use App\Rules\Turnstile;
use Illuminate\Validation\Rule;

/**
 * Rules shared by the web app, the API and the public page.
 */
class HiringRules
{
    /**
     * @return array<string, mixed>
     */
    public static function job(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:10000'],
            'kind' => ['required', Rule::enum(JobKind::class)],
            'place' => ['required', Rule::enum(JobPlace::class)],
            'city' => ['nullable', 'string', 'max:100'],
            'pay' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer'],
            'owner_id' => ['required', 'integer'],
            'open' => ['required', 'boolean'],
            'closes_on' => ['nullable', 'date_format:Y-m-d'],
            ...Questions::rules(),
        ];
    }

    /**
     * What someone who applies sends.
     *
     * @return array<string, mixed>
     */
    public static function application(JobOpening $job): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[\d\s+()\-.\x{0660}-\x{0669}]{5,40}$/u'],
            'link' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'message' => ['nullable', 'string', 'max:5000'],
            'cv' => ['required', 'file', 'mimes:pdf,doc,docx', 'extensions:pdf,doc,docx', 'max:'.(Hiring::MAX_CV_MB * 1024)],
            'cf-turnstile-response' => [new Turnstile],
            ...Questions::answerRules($job->questions),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function stage(): array
    {
        return ['stage' => ['required', Rule::enum(HiringStage::class)->only(HiringStage::movable())]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function note(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function filter(): array
    {
        return ['stage' => ['nullable', Rule::enum(HiringStage::class)]];
    }
}
