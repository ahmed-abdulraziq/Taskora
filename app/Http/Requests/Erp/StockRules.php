<?php

namespace App\Http\Requests\Erp;

use App\Domain\Erp\Actions\ManagePurchase;
use App\Domain\Erp\Enums\PurchaseStatus;
use App\Domain\Erp\Enums\StockReason;
use Illuminate\Validation\Rule;

/**
 * Validation shared by the web and API stock and purchasing controllers.
 */
class StockRules
{
    private const MONEY = ['numeric', 'decimal:0,2', 'min:0', 'max:999999999'];

    private const QUANTITY = ['numeric', 'decimal:0,4', 'min:0', 'max:9999999'];

    private const DAY = ['date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'];

    /**
     * @return array<string, mixed>
     */
    public static function supplier(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'tax_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function purchase(): array
    {
        return [
            'supplier_id' => ['required', 'integer'],
            'supplier_ref' => ['nullable', 'string', 'max:60'],
            'ordered_on' => ['nullable', ...self::DAY],
            'expected_on' => ['nullable', ...self::DAY],
            'extra_costs' => ['nullable', ...self::MONEY],
            'note' => ['nullable', 'string', 'max:1000'],
            'lines' => ['present', 'array', 'max:'.ManagePurchase::MAX_LINES],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', ...self::QUANTITY, 'gt:0'],
            'lines.*.unit_price' => ['required', ...self::MONEY],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
        ];
    }

    /**
     * Goods received or sent back.
     *
     * @return array<string, mixed>
     */
    public static function goods(): array
    {
        return [
            'day' => ['required', ...self::DAY],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'max:'.ManagePurchase::MAX_LINES],
            'lines.*.id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', ...self::QUANTITY],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function count(): array
    {
        return [
            'day' => ['required', ...self::DAY],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'max:1000'],
            'lines.*.item_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', ...self::QUANTITY],
            'lines.*.unit_cost' => ['nullable', ...self::MONEY],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function takeOut(): array
    {
        return [
            'reason' => ['required', Rule::in(array_column(StockReason::manual(), 'value'))],
            'quantity' => ['required', ...self::QUANTITY, 'gt:0'],
            'day' => ['required', ...self::DAY],
            'project_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function purchaseFilters(): array
    {
        return [
            'status' => ['nullable', Rule::enum(PurchaseStatus::class)],
            'supplier_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function movementFilters(): array
    {
        return [
            'item_id' => ['nullable', 'integer'],
            'reason' => ['nullable', Rule::enum(StockReason::class)],
        ];
    }
}
