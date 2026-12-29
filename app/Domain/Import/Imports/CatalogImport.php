<?php

namespace App\Domain\Import\Imports;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageCatalog;
use App\Domain\Erp\Actions\ManageStock;
use App\Domain\Erp\Enums\ItemKind;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Import\Support\CellText;
use App\Domain\Import\Support\SheetImport;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * The ERP's services and products. For a company that keeps stock, a
 * product's quantity and what one cost start its stock.
 */
class CatalogImport extends SheetImport
{
    public function __construct(private Company $company, private bool $tracksStock, private bool $withQuantity) {}

    public function key(): string
    {
        return 'items';
    }

    public function columns(): array
    {
        return ['name', 'kind', 'sku', 'unit', 'price', 'tax_rate', 'description', ...($this->withQuantity ? ['quantity', 'unit_cost'] : [])];
    }

    protected function rules(): array
    {
        $money = ['numeric', 'decimal:0,2', 'min:0', 'max:999999999'];

        return [
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['nullable', 'string', 'max:60'],
            'unit' => ['nullable', 'string', 'max:30'],
            'price' => ['required', ...$money],
            'tax_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'quantity' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:9999999'],
            'unit_cost' => ['nullable', ...$money],
        ];
    }

    protected function options(): array
    {
        return ['kind'];
    }

    protected function inspect(array $rows): array
    {
        $names = [];
        $codes = [];

        foreach (CatalogItem::query()->get(['id', 'name', 'sku']) as $item) {
            $names[mb_strtolower($item->name)] = 'taken';
            $codes[mb_strtolower((string) $item->sku)] = 'sku_taken';
        }

        $kinds = $this->words('kinds', array_column(ItemKind::cases(), 'value'));
        $out = [];

        foreach ($rows as $row) {
            foreach (['price', 'tax_rate', 'quantity', 'unit_cost'] as $column) {
                if (($row[$column] ?? '') !== '') {
                    $row[$column] = CellText::number(rtrim($row[$column], '%'));
                }
            }

            $name = mb_strtolower($row['name'] ?? '');
            $code = mb_strtolower($row['sku'] ?? '');
            $quantity = $row['quantity'] ?? '';
            $typed = $row['kind'] ?? '';
            // Something counted is a product, whatever the file leaves out.
            $kind = $typed === '' ? ($quantity !== '' ? 'product' : 'service') : $this->pick($typed, $kinds);
            $row['kind'] = $kind ?? $typed;

            $error = match (true) {
                $kind === null => 'kind',
                isset($names[$name]) => $names[$name],
                $code !== '' && isset($codes[$code]) => $codes[$code],
                $quantity !== '' && $kind !== ItemKind::Product->value => 'quantity_of_service',
                is_numeric($quantity) && $quantity > 0 && ($row['unit_cost'] ?? '') === '' => 'cost_required',
                default => null,
            };

            $names[$name] ??= 'twice';
            $codes[$code] ??= 'sku_twice';
            $out[] = ['values' => $row, 'error' => $error === null ? null : $this->error($error)];
        }

        return $out;
    }

    protected function save(array $rows, User $actor): void
    {
        $catalog = app(ManageCatalog::class);
        $counted = [];

        foreach ($rows as $row) {
            $filled = array_filter($row, fn (string $value) => $value !== '');
            $item = $catalog->create($this->company, [
                ...array_diff_key($filled, ['quantity' => 1, 'unit_cost' => 1]),
                'tracks_stock' => $this->tracksStock,
            ]);

            if ($this->withQuantity && (float) ($filled['quantity'] ?? 0) > 0) {
                $counted[] = ['item_id' => $item->id, 'quantity' => $filled['quantity'], 'unit_cost' => $filled['unit_cost'] ?? null];
            }
        }

        if ($counted !== []) {
            app(ManageStock::class)->count($this->company, $actor, [
                'day' => app(CompanyCalendar::class)->today()->toDateString(),
                'lines' => $counted,
            ]);
        }
    }

    protected function examples(): array
    {
        $words = fn (string $key) => (string) __('imports.items.example.'.$key);
        $kind = fn (string $key) => (string) (((array) __('imports.items.kinds.'.$key))[0] ?? $key);

        return [
            ['name' => $words('service'), 'kind' => $kind('service'), 'unit' => $words('hour'), 'price' => '250'],
            ['name' => $words('product'), 'kind' => $kind('product'), 'sku' => 'PRD-001', 'unit' => $words('piece'), 'price' => '1200.50', 'quantity' => '10', 'unit_cost' => '900'],
        ];
    }
}
