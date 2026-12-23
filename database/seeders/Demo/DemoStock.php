<?php

namespace Database\Seeders\Demo;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\IssueDocument;
use App\Domain\Erp\Actions\ManageCatalog;
use App\Domain\Erp\Actions\ManageErp;
use App\Domain\Erp\Actions\ManagePurchase;
use App\Domain\Erp\Actions\ManageStock;
use App\Domain\Erp\Actions\ManageSupplier;
use App\Domain\Erp\Actions\SaveDocument;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\PurchaseLine;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * The products a demo company sells beside its services: what it started
 * with, a purchase that came and one on its way late, a sale, and a
 * product running low.
 */
class DemoStock
{
    public function __construct(
        private ManageErp $erp,
        private ManageCatalog $catalog,
        private ManageStock $stock,
        private ManageSupplier $suppliers,
        private ManagePurchase $purchases,
        private SaveDocument $save,
        private IssueDocument $issue,
        private CompanyCalendar $calendar,
    ) {}

    /**
     * @param  array<int, Client>  $clients
     */
    public function build(Company $company, User $owner, array $clients): void
    {
        $text = fn (string $ar, string $en) => $company->locale === 'ar' ? $ar : $en;
        $today = $this->calendar->today();
        $day = fn (int $ago) => $today->subDays($ago)->toDateString();
        $this->erp->update($company, $owner, ['uses_stock' => true]);

        /** @var list<CatalogItem> $items */
        $items = array_map(fn (array $row) => $this->catalog->create($company, [
            'kind' => 'product', 'name' => $row[0], 'sku' => $row[1], 'unit' => $text('قطعة', 'pc'), 'price' => $row[2], 'tracks_stock' => true, 'low_at' => $row[3],
        ]), [
            [$text('شاشة لمس للكاشير', 'Checkout touch screen'), 'POS-10', '1850', '3'],
            [$text('طابعة إيصالات', 'Receipt printer'), 'PRN-80', '620', '5'],
            [$text('قارئ باركود', 'Barcode scanner'), 'SCN-2D', '340', '5'],
        ]);

        $this->stock->count($company, $owner, ['day' => $day(40), 'lines' => [
            ['item_id' => $items[0]->id, 'quantity' => '4', 'unit_cost' => '1200'],
            ['item_id' => $items[1]->id, 'quantity' => '12', 'unit_cost' => '410'],
            ['item_id' => $items[2]->id, 'quantity' => '6', 'unit_cost' => '190'],
        ]]);

        $supplier = $this->suppliers->create($company, ['name' => $text('مؤسسة الأجهزة المتحدة', 'United Devices'), 'contact_name' => $text('سالم', 'Salem'), 'phone' => '+966 11 000 0000', 'email' => 'sales@devices.test']);
        $this->suppliers->create($company, ['name' => $text('مستودع الطرفيات', 'Peripherals Depot')]);
        $buy = fn (array $lines, array $more) => $this->purchases->order($company, $this->purchases->create($company, $owner, [
            'supplier_id' => $supplier->id, 'lines' => $lines, ...$more,
        ]), $owner);

        $came = $buy([
            ['item_id' => $items[0]->id, 'quantity' => '6', 'unit_price' => '1250', 'tax_rate' => '15'],
            ['item_id' => $items[2]->id, 'quantity' => '10', 'unit_price' => '180', 'tax_rate' => '15'],
        ], ['ordered_on' => $day(30), 'expected_on' => $day(22), 'extra_costs' => '300', 'supplier_ref' => 'INV-7741']);
        $this->purchases->receive($came, $owner, ['day' => $day(23), 'lines' => array_values($came->lines()->get()
            ->map(fn (PurchaseLine $line) => ['id' => $line->id, 'quantity' => $line->quantity])->all())]);
        $this->purchases->pay($came, $owner, ['amount' => '5000', 'paid_on' => $day(15), 'method' => 'transfer', 'reference' => 'TR-1180']);

        $buy([['item_id' => $items[1]->id, 'quantity' => '20', 'unit_price' => '405', 'tax_rate' => '15']], ['ordered_on' => $day(12), 'expected_on' => $day(2)]);

        if ($clients === []) {
            return;
        }

        $this->issue->handle($company, $this->save->create(DocumentType::Statement, $owner, [
            'client_id' => $clients[0]->id,
            'title' => $text('أجهزة الفرع الجديد', 'Devices for the new branch'),
            'language' => $company->locale === 'ar' ? 'ar' : 'en',
            'issued_on' => $day(8),
            'lines' => array_map(fn (int $i, string $quantity) => [
                'item_id' => $items[$i]->id, 'description' => $items[$i]->name, 'unit' => $items[$i]->unit, 'quantity' => $quantity, 'unit_price' => $items[$i]->price,
            ], [0, 1, 2], ['3', '8', '4']),
        ]), $owner);
        $this->stock->takeOut($items[2], $owner, ['reason' => 'damaged', 'quantity' => '1', 'day' => $day(4), 'note' => $text('سقط أثناء النقل', 'Dropped on the way')]);
    }
}
