<?php

namespace App\Domain\Intake\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageLead;
use App\Domain\Erp\Enums\LeadSource;
use App\Domain\Intake\Enums\FormTarget;
use App\Domain\Intake\Models\FormEntry;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Intake\Notifications\FormAnswered;
use App\Domain\Intake\Support\FormAccess;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Actions\CreateTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes what someone outside the company sent: keeps it, makes the
 * possible client or the task, and tells whoever looks after it. Runs
 * inside the form's company.
 */
class SubmitForm
{
    public function __construct(private FormAccess $access, private ManageLead $leads, private CreateTask $tasks) {}

    /**
     * @param  array<string, mixed>  $data  validated by IntakeRules::answers()
     */
    public function handle(Company $company, RequestForm $form, array $data): ?FormEntry
    {
        $owner = $this->access->responsible($form, $company);

        if (! $owner) {
            return null;
        }

        $entry = DB::transaction(function () use ($company, $form, $data, $owner) {
            $entry = new FormEntry([
                'company_id' => $company->id,
                'request_form_id' => $form->id,
                'name' => trim((string) $data['name']),
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'organization' => $data['organization'] ?? null,
                'message' => trim((string) $data['message']),
                'answers' => $this->answers($form, $data['answers'] ?? []),
            ]);

            if ($form->target === FormTarget::Lead) {
                $entry->lead_id = $this->leads->create($company, $owner, [
                    'name' => $entry->organization ?: $entry->name,
                    'contact_name' => $entry->organization ? $entry->name : null,
                    'email' => $entry->email,
                    'phone' => $entry->phone,
                    'source' => LeadSource::Website,
                    'owner_id' => $owner->id,
                    'note' => $this->text($form, $entry),
                ])->id;
            } elseif ($form->project instanceof Project) {
                $entry->task_id = $this->task($form, $form->project, $owner, $entry);
            }

            $entry->save();

            return $entry;
        });

        $owner->notify((new FormAnswered($entry, $form->name, $company->slug))->locale($owner->locale ?? $company->locale));

        return $entry;
    }

    private function task(RequestForm $form, Project $project, User $owner, FormEntry $entry): int
    {
        return $this->tasks->handle($project, $owner, [
            'title' => mb_strimwidth($form->name.': '.($entry->organization ?: $entry->name), 0, 200, '…'),
            'description' => $this->text($form, $entry, true),
            'assignee_ids' => [$owner->id],
        ])->id;
    }

    /**
     * Each question with its answer, as it was asked then.
     *
     * @param  array<string, mixed>  $given
     * @return list<array{label: string, answer: string}>
     */
    private function answers(RequestForm $form, array $given): array
    {
        $answers = [];

        foreach ($form->questions as $question) {
            $answer = trim((string) ($given[$question['id']] ?? ''));

            if ($answer !== '') {
                $answers[] = ['label' => $question['label'], 'answer' => $answer];
            }
        }

        return $answers;
    }

    private function text(RequestForm $form, FormEntry $entry, bool $contact = false): string
    {
        return implode("\n\n", array_filter([
            $contact ? implode("\n", array_filter([$entry->name, $entry->organization, $entry->email, $entry->phone])) : null,
            $entry->message,
            implode("\n", array_map(fn (array $a) => $a['label'].': '.$a['answer'], $entry->answers)),
        ]));
    }
}
