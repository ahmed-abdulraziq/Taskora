<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Enums\LineKind;
use App\Domain\Erp\Models\BilledEntry;
use App\Domain\Erp\Models\DocumentLine;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Queries\UnbilledWork;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A draft statement of dues out of a client's approved hours and
 * expenses. The hours are claimed from here on, so a second statement
 * can't bill them again.
 */
class BuildStatement
{
    public function __construct(private UnbilledWork $work, private SaveDocument $save, private Erp $erp) {}

    /**
     * @param  array{client_id: int, project_id?: int|null, from?: string|null, to: string, group_by?: string|null, include_expenses?: bool, language?: string|null}  $data
     */
    public function handle(User $actor, array $data): ErpDocument
    {
        try {
            return DB::transaction(fn () => $this->build($actor, $data));
        } catch (UniqueConstraintViolationException) {
            // Two people built the same statement at the same moment.
            throw ValidationException::withMessages(['client_id' => __('erp.errors.already_billed')]);
        }
    }

    /**
     * @param  array{client_id: int, project_id?: int|null, from?: string|null, to: string, group_by?: string|null, include_expenses?: bool, language?: string|null}  $data
     */
    private function build(User $actor, array $data): ErpDocument
    {
        $work = $this->work->for($data);
        $expenses = ($data['include_expenses'] ?? true) ? $work['expenses'] : $work['expenses']->take(0);

        if ($work['groups'] === [] && $expenses->isEmpty()) {
            throw ValidationException::withMessages(['client_id' => __('erp.errors.nothing_to_bill')]);
        }

        if (count($work['groups']) + $expenses->count() > SaveDocument::MAX_LINES) {
            throw ValidationException::withMessages(['group_by' => __('erp.errors.too_many_lines', ['n' => SaveDocument::MAX_LINES])]);
        }

        $language = ($data['language'] ?? null) === 'en' ? 'en' : 'ar';
        $document = $this->save->create(DocumentType::Statement, $actor, [
            'client_id' => $data['client_id'],
            'project_id' => $data['project_id'] ?? null,
            'language' => $language,
            'period_from' => $data['from'] ?? null,
            'period_to' => $data['to'],
        ]);
        $taxRate = $this->erp->settings()->defaultTaxRate();
        $position = 0;

        foreach ($work['groups'] as $group) {
            $line = $this->line($document, $position++, LineKind::Hours, [
                'project_id' => $group['project']['id'],
                'description' => match (true) {
                    $group['person'] !== null => $group['project']['name'].' - '.$group['person']['name'],
                    $group['task'] !== null => $group['project']['name'].' - '.$group['task']['reference'].' '.$group['task']['title'],
                    default => $group['project']['name'],
                },
                'unit' => __('erp.units.hour', locale: $language),
                'quantity' => $group['hours'],
                'unit_price' => $group['rate'] ?? '0.00',
                'tax_rate' => $taxRate,
            ]);

            foreach (array_chunk($group['entry_ids'], 500) as $ids) {
                BilledEntry::query()->insert(array_map(fn (int $id) => [
                    'company_id' => $document->company_id,
                    'document_id' => $document->id,
                    'line_id' => $line->id,
                    'time_entry_id' => $id,
                ], $ids));
            }
        }

        foreach ($expenses as $expense) {
            $line = $this->line($document, $position++, LineKind::Expense, [
                'project_id' => $expense->project_id,
                'description' => implode(' - ', array_filter([
                    __('erp.categories.'.$expense->category->value, locale: $language),
                    $expense->vendor,
                    $expense->description,
                ])),
                'unit' => null,
                'quantity' => '1',
                // Without the tax the company paid; its own is added below.
                'unit_price' => $this->erp->expenseNet($expense),
                'tax_rate' => $taxRate,
            ]);
            $claimed = Expense::query()->whereKey($expense->id)->whereNull('line_id')->update(['line_id' => $line->id]);

            if ($claimed !== 1) {
                throw ValidationException::withMessages(['client_id' => __('erp.errors.already_billed')]);
            }
        }

        return $this->save->retotal($document);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function line(ErpDocument $document, int $position, LineKind $kind, array $data): DocumentLine
    {
        return DocumentLine::query()->create([
            ...$data,
            'company_id' => $document->company_id,
            'document_id' => $document->id,
            'position' => $position,
            'kind' => $kind,
            'description' => mb_substr((string) $data['description'], 0, 1000),
            'net' => Money::times($data['quantity'], $data['unit_price']),
        ]);
    }
}
