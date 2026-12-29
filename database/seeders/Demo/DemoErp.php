<?php

namespace Database\Seeders\Demo;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\BuildStatement;
use App\Domain\Erp\Actions\IssueDocument;
use App\Domain\Erp\Actions\ManageCatalog;
use App\Domain\Erp\Actions\ManageErp;
use App\Domain\Erp\Actions\ManageExpense;
use App\Domain\Erp\Actions\ManageRates;
use App\Domain\Erp\Actions\RecordPayment;
use App\Domain\Erp\Actions\SaveDocument;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Queries\UnbilledWork;
use App\Domain\Erp\Support\Money;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The ERP side of a demo company: its registered details, catalogue and
 * rates, quotes in every state, statements made from its own approved
 * hours with what was paid on them, expenses, and its people's leave,
 * attendance, advances and salaries, and the products it buys and sells.
 */
class DemoErp
{
    private Company $company;

    private User $owner;

    private bool $arabic;

    public function __construct(
        private ManageErp $manage,
        private ManageCatalog $catalog,
        private ManageRates $rates,
        private SaveDocument $save,
        private IssueDocument $issue,
        private BuildStatement $build,
        private UnbilledWork $work,
        private RecordPayment $pay,
        private ManageExpense $expenses,
        private DemoPeople $staff,
        private DemoPayroll $salaries,
        private DemoStock $stock,
    ) {}

    /**
     * Runs inside the company, after its projects, clients and time exist.
     *
     * @param  array<int, User>  $people
     * @param  array<int, CompanyRole>  $roles  by user id
     */
    public function build(Company $company, User $owner, array $people, array $roles): void
    {
        $this->company = $company;
        $this->owner = $owner;
        $this->arabic = $company->locale === 'ar';
        $clients = Client::query()->whereNull('archived_at')->orderBy('id')->get()->all();

        $this->settings($clients);
        $staff = array_values(array_filter($people, fn (User $user) => $roles[$user->id] !== CompanyRole::Guest));
        $this->prices($staff);
        $this->spend();
        $this->quotes($clients);
        $this->statements($clients);
        $this->stock->build($company, $owner, $clients);
        $this->staff->build($company, $owner, $staff);
        $this->salaries->build($company, $owner, $staff);
    }

    private function text(string $ar, string $en): string
    {
        return $this->arabic ? $ar : $en;
    }

    /**
     * @param  array<int, Client>  $clients
     */
    private function settings(array $clients): void
    {
        $this->manage->enable($this->company, $this->owner)->forceFill(['leads_see_profit' => true])->save();
        $this->manage->update($this->company, $this->owner, [
            'currency' => 'SAR',
            'tax_registered' => true,
            'tax_rate' => '15',
            'terms' => $this->text("الأسعار بعملة المستند وقبل الضريبة.\nيبدأ العمل بعد قبول العرض.", "Prices are in the document's currency, before tax.\nWork starts once the quote is accepted."),
            'legal' => $this->legal($this->company->name, 1),
        ]);

        foreach ($clients as $n => $client) {
            $client->forceFill(['legal' => $this->legal($client->name, $n + 2), 'payment_days' => $n % 2 === 0 ? 15 : null])->save();
        }
    }

    /**
     * Made-up numbers in the shape Saudi ones have.
     *
     * @return array<string, string>
     */
    private function legal(string $name, int $n): array
    {
        return [
            'legal_name' => $name,
            'tax_number' => '3'.str_pad((string) $n, 13, '0', STR_PAD_LEFT).'3',
            'registration_number' => '10'.str_pad((string) $n, 8, '0', STR_PAD_LEFT),
            'building' => (string) (1000 + $n * 7),
            'street' => $this->text('شارع العليا', 'Olaya Street'),
            'district' => $this->text('حي العليا', 'Al Olaya'),
            'city' => $this->text('الرياض', 'Riyadh'),
            'postal_code' => '12'.(211 + $n),
            'country' => 'SA',
        ];
    }

    /**
     * @param  array<int, User>  $people
     */
    private function prices(array $people): void
    {
        foreach ([
            ['service', $this->text('تصميم واجهات', 'Interface design'), '4500', $this->text('شاشة', 'screen')],
            ['service', $this->text('باقة دعم شهرية', 'Monthly support plan'), '3200', $this->text('شهر', 'month')],
            ['service', $this->text('تدريب المستخدمين', 'User training'), '1500', $this->text('يوم', 'day')],
            ['product', $this->text('جهاز نقطة بيع', 'Point of sale device'), '1850', $this->text('قطعة', 'piece')],
        ] as $i => [$kind, $name, $price, $unit]) {
            $this->catalog->create($this->company, ['kind' => $kind, 'name' => $name, 'price' => $price, 'unit' => $unit, 'sku' => 'SV-'.(101 + $i), 'tax_rate' => null, 'description' => null]);
        }

        $this->rates->setBillRate($this->company, $this->owner, 'default', null, '220');
        $first = Project::query()->whereNotNull('client_id')->orderBy('id')->first();

        if ($first) {
            $this->rates->setBillRate($this->company, $this->owner, 'project', $first->id, '260');
        }

        foreach (array_values($people) as $i => $person) {
            $this->rates->setCostRate($this->company, $this->owner, $person->id, (string) (45 + ($i % 5) * 10), now()->subYear()->startOfYear()->toDateString());
        }
    }

    private function spend(): void
    {
        $projects = Project::query()->whereNotNull('client_id')->whereNull('archived_at')->orderBy('id')->limit(2)->get()->all();
        $rows = [
            ['software', $this->text('اشتراك خرائط للتطبيق', 'Maps subscription for the app'), 'Mapbox', '460', '60', 30, 'approved'],
            ['travel', $this->text('زيارة موقع العميل', 'Visit to the client’s site'), $this->text('تاكسي', 'Taxi'), '185', '0', 18, 'reimbursed'],
            ['meals', $this->text('غداء مع فريق العميل', 'Lunch with the client’s team'), null, '240', '31.30', 4, 'submitted'],
            ['equipment', $this->text('شاشة للاختبار', 'A screen for testing'), null, '1150', '150', 2, 'submitted'],
        ];

        foreach ($rows as $i => [$category, $description, $vendor, $amount, $tax, $daysAgo, $end]) {
            $project = $projects === [] ? null : $projects[$i % count($projects)];
            $expense = $this->expenses->create($this->company, $this->owner, [
                'project_id' => $project?->id,
                'category' => $category,
                'description' => $description,
                'vendor' => $vendor,
                'amount' => $amount,
                'tax_amount' => $tax,
                'spent_on' => now()->subDays($daysAgo)->toDateString(),
                'billable' => $project !== null && $i < 2,
                'reimbursable' => $i !== 0,
            ]);

            if ($end !== 'submitted') {
                $this->expenses->approve($expense, $this->owner);
            }

            if ($end === 'reimbursed') {
                $this->expenses->reimburse($expense, $this->owner);
            }
        }
    }

    /**
     * One accepted, one waiting for an answer, one still a draft.
     *
     * @param  array<int, Client>  $clients
     */
    private function quotes(array $clients): void
    {
        foreach ([[45, true], [6, false], [null, false]] as $i => [$daysAgo, $accepted]) {
            if ($clients === []) {
                return;
            }

            $quote = $this->save->create(DocumentType::Quote, $this->owner, [
                'client_id' => $clients[$i % count($clients)]->id,
                'language' => $this->company->locale,
                'title' => $this->text(['المرحلة الأولى', 'الدعم السنوي', 'أجهزة الفروع'][$i], ['Phase one', 'Yearly support', 'Branch devices'][$i]),
                'issued_on' => $daysAgo ? now()->subDays($daysAgo)->toDateString() : null,
                'discount_percent' => $i === 1 ? '10' : '0',
                'lines' => [
                    ['description' => $this->text('تصميم واجهات', 'Interface design'), 'quantity' => 4 + $i, 'unit_price' => '4500', 'unit' => $this->text('شاشة', 'screen')],
                    ['description' => $this->text('تدريب المستخدمين', 'User training'), 'quantity' => 2, 'unit_price' => '1500', 'unit' => $this->text('يوم', 'day')],
                ],
            ]);

            if ($daysAgo) {
                $quote = $this->issue->handle($this->company, $quote, $this->owner);
            }

            // Set here and not through RespondToQuote, which emails people.
            if ($accepted) {
                $quote->forceFill([
                    'status' => DocumentStatus::Accepted,
                    'viewed_at' => now()->subDays($daysAgo - 1),
                    'responded_at' => now()->subDays($daysAgo - 2),
                    'response_name' => $clients[0]->contact_name ?? $clients[0]->name,
                ])->save();
            }
        }
    }

    /**
     * Two statements of each client's approved hours: an older one that
     * was paid, and a later one that was paid in part or not at all.
     *
     * @param  array<int, Client>  $clients
     */
    private function statements(array $clients): void
    {
        foreach ([5, 2] as $round => $weeksAgo) {
            foreach ($clients as $n => $client) {
                $day = CarbonImmutable::now()->subWeeks($weeksAgo);
                $filters = ['client_id' => $client->id, 'to' => $day->subDay()->toDateString(), 'group_by' => $n % 2 === 0 ? 'project' : 'person'];
                $found = $this->work->for($filters);

                if ($found['groups'] === [] && $found['expenses']->isEmpty()) {
                    continue;
                }

                $draft = $this->build->handle($this->owner, [...$filters, 'language' => $this->company->locale]);
                $draft = $this->save->update($draft, ['issued_on' => $day->toDateString()]);
                $statement = $this->issue->handle($this->company, $draft, $this->owner);
                $amount = match (true) {
                    $round === 0 => $statement->total,
                    $n % 2 === 0 => Money::percent($statement->total, '50'),
                    default => '0',
                };

                if (Money::compare($amount, '0') > 0) {
                    $this->pay->handle($statement, $this->owner, [
                        'amount' => $amount,
                        'paid_on' => $day->addDays(9)->toDateString(),
                        'method' => 'transfer',
                        'reference' => 'TRF-'.(4100 + $round * 10 + $n),
                    ]);
                }
            }
        }
    }
}
