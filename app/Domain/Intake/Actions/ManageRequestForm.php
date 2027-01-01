<?php

namespace App\Domain\Intake\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Intake\Enums\FormTarget;
use App\Domain\Intake\Enums\QuestionType;
use App\Domain\Intake\Models\FormEntry;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Intake\Support\FormAccess;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Makes, changes and removes the company's public forms.
 */
class ManageRequestForm
{
    public function __construct(private FormAccess $access) {}

    /**
     * @param  array<string, mixed>  $data  validated by IntakeRules::form()
     */
    public function create(Company $company, User $actor, array $data): RequestForm
    {
        return RequestForm::query()->create([
            ...$this->checked($actor, $data),
            'company_id' => $company->id,
            'token' => Str::random(20),
            'created_by' => $actor->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(RequestForm $form, User $actor, array $data): RequestForm
    {
        $form->fill($this->checked($actor, $data, $form))->save();

        return $form;
    }

    /**
     * What came in goes too; the possible clients and tasks stay.
     */
    public function delete(RequestForm $form): void
    {
        $form->delete();
    }

    public function deleteEntry(FormEntry $entry): void
    {
        $entry->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function checked(User $actor, array $data, ?RequestForm $form = null): array
    {
        $target = FormTarget::from((string) $data['target']);
        $projectId = $target === FormTarget::Task ? (int) ($data['project_id'] ?? 0) : null;
        $same = $form && $form->target === $target && $form->project_id === $projectId;

        // Left as it was by someone who couldn't have set it, it stays.
        if (! $same) {
            if ($target === FormTarget::Lead && ! $this->access->canMakeLeads()) {
                throw ValidationException::withMessages(['target' => __('intake.errors.leads')]);
            }

            if ($target === FormTarget::Task && ! $this->access->projectsFor($actor)->contains('id', $projectId)) {
                throw ValidationException::withMessages(['project_id' => __('intake.errors.project')]);
            }
        }

        if (! $this->access->owners($target)->contains('id', (int) $data['owner_id'])) {
            throw ValidationException::withMessages(['owner_id' => __('intake.errors.owner')]);
        }

        /** @var array<string, string> $asks */
        $asks = $data['asks'];

        // Someone has to be reachable.
        if ($asks['email'] !== 'required' && $asks['phone'] !== 'required') {
            throw ValidationException::withMessages(['asks' => __('intake.errors.contact')]);
        }

        return [
            'name' => $data['name'],
            'intro' => $data['intro'] ?? null,
            'thanks' => $data['thanks'] ?? null,
            'target' => $target,
            'project_id' => $projectId,
            'owner_id' => (int) $data['owner_id'],
            'asks' => array_intersect_key($asks, array_flip(RequestForm::ASKS)),
            'questions' => $this->questions($data['questions'] ?? []),
            'open' => (bool) $data['open'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $questions
     * @return list<array{id: string, label: string, type: string, required: bool, options: list<string>}>
     */
    private function questions(array $questions): array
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
}
