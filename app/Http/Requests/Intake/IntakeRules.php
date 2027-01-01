<?php

namespace App\Http\Requests\Intake;

use App\Domain\Intake\Enums\FormTarget;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Intake\Support\Questions;
use App\Rules\Turnstile;
use Illuminate\Validation\Rule;

/**
 * Rules shared by the web app, the API and the public page.
 */
class IntakeRules
{
    /**
     * @return array<string, mixed>
     */
    public static function form(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'intro' => ['nullable', 'string', 'max:3000'],
            'thanks' => ['nullable', 'string', 'max:500'],
            'target' => ['required', Rule::enum(FormTarget::class)],
            'project_id' => ['nullable', 'required_if:target,task', 'integer'],
            'owner_id' => ['required', 'integer'],
            'open' => ['required', 'boolean'],
            'asks' => ['required', 'array:'.implode(',', RequestForm::ASKS)],
            ...array_fill_keys(array_map(fn (string $ask) => 'asks.'.$ask, RequestForm::ASKS), ['required', Rule::in(RequestForm::MODES)]),
            ...Questions::rules(),
        ];
    }

    /**
     * What someone outside sends, by what the form asks.
     *
     * @return array<string, mixed>
     */
    public static function answers(RequestForm $form): array
    {
        $types = ['email' => ['email:rfc', 'max:255'], 'phone' => ['max:40', 'regex:/^[\d\s+()\-.\x{0660}-\x{0669}]{5,40}$/u'], 'organization' => ['max:150']];
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:5000'],
            'cf-turnstile-response' => [new Turnstile],
        ];

        foreach ($types as $ask => $type) {
            if (($form->asks[$ask] ?? 'hidden') !== 'hidden') {
                $rules[$ask] = [$form->asks[$ask] === 'required' ? 'required' : 'nullable', 'string', ...$type];
            }
        }

        return [...$rules, ...Questions::answerRules($form->questions)];
    }
}
