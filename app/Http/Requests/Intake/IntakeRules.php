<?php

namespace App\Http\Requests\Intake;

use App\Domain\Intake\Enums\FormTarget;
use App\Domain\Intake\Enums\QuestionType;
use App\Domain\Intake\Models\RequestForm;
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
            'questions' => ['nullable', 'array', 'max:'.RequestForm::MAX_QUESTIONS],
            'questions.*.label' => ['required', 'string', 'max:200'],
            'questions.*.type' => ['required', Rule::enum(QuestionType::class)],
            'questions.*.required' => ['nullable', 'boolean'],
            'questions.*.options' => ['nullable', 'array', 'max:20'],
            'questions.*.options.*' => ['nullable', 'string', 'max:100'],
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
            'answers' => ['nullable', 'array'],
            'cf-turnstile-response' => [new Turnstile],
        ];

        foreach ($types as $ask => $type) {
            if (($form->asks[$ask] ?? 'hidden') !== 'hidden') {
                $rules[$ask] = [$form->asks[$ask] === 'required' ? 'required' : 'nullable', 'string', ...$type];
            }
        }

        foreach ($form->questions as $question) {
            $rules['answers.'.$question['id']] = [
                $question['required'] ? 'required' : 'nullable',
                'string',
                ...match (QuestionType::from($question['type'])) {
                    QuestionType::Choice => [Rule::in($question['options'])],
                    QuestionType::Text => ['max:300'],
                    QuestionType::Long => ['max:5000'],
                },
            ];
        }

        return $rules;
    }

    /**
     * The questions' own words in place of answers.q1.
     *
     * @return array<string, string>
     */
    public static function names(RequestForm $form): array
    {
        return collect($form->questions)->mapWithKeys(fn (array $q) => ['answers.'.$q['id'] => $q['label']])->all();
    }
}
