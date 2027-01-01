<?php

namespace App\Domain\Intake\Support;

use App\Domain\Intake\Enums\QuestionType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The questions a company adds to one of its public pages, and their
 * answers.
 */
class Questions
{
    public const MAX = 15;

    /**
     * @param  array<int, array<string, mixed>>  $questions
     * @return list<array{id: string, label: string, type: string, required: bool, options: list<string>}>
     */
    public static function clean(array $questions): array
    {
        $clean = [];

        foreach (array_values($questions) as $i => $question) {
            $options = $question['type'] === QuestionType::Choice->value
                ? array_values(array_unique(array_filter(array_map(fn ($o) => trim((string) $o), $question['options'] ?? []))))
                : [];

            if ($question['type'] === QuestionType::Choice->value && count($options) < 2) {
                throw ValidationException::withMessages(["questions.{$i}.options" => __('intake.errors.options')]);
            }

            $clean[] = [
                'id' => 'q'.($i + 1),
                'label' => trim((string) $question['label']),
                'type' => (string) $question['type'],
                'required' => (bool) ($question['required'] ?? false),
                'options' => $options,
            ];
        }

        return $clean;
    }

    /**
     * Each question with its answer, as it was asked then.
     *
     * @param  list<array{id: string, label: string, type: string, required: bool, options: list<string>}>  $questions
     * @param  array<string, mixed>  $given
     * @return list<array{label: string, answer: string}>
     */
    public static function answers(array $questions, array $given): array
    {
        $answers = [];

        foreach ($questions as $question) {
            $answer = trim((string) ($given[$question['id']] ?? ''));

            if ($answer !== '') {
                $answers[] = ['label' => $question['label'], 'answer' => $answer];
            }
        }

        return $answers;
    }

    /**
     * What a question can be.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'questions' => ['nullable', 'array', 'max:'.self::MAX],
            'questions.*.label' => ['required', 'string', 'max:200'],
            'questions.*.type' => ['required', Rule::enum(QuestionType::class)],
            'questions.*.required' => ['nullable', 'boolean'],
            'questions.*.options' => ['nullable', 'array', 'max:20'],
            'questions.*.options.*' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * What an answer to each can be.
     *
     * @param  list<array{id: string, label: string, type: string, required: bool, options: list<string>}>  $questions
     * @return array<string, mixed>
     */
    public static function answerRules(array $questions): array
    {
        $rules = ['answers' => ['nullable', 'array']];

        foreach ($questions as $question) {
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
     * @param  list<array{id: string, label: string, type: string, required: bool, options: list<string>}>  $questions
     * @return array<string, string>
     */
    public static function names(array $questions): array
    {
        return collect($questions)->mapWithKeys(fn (array $q) => ['answers.'.$q['id'] => $q['label']])->all();
    }
}
