<?php

namespace App\Domain\Erp\Support;

use Brick\Math\BigDecimal;

/**
 * What one project (or a client's work outside any project) adds up to
 * while the profit report goes through the rows.
 */
class ProfitSum
{
    public BigDecimal $revenue;

    public BigDecimal $labor;

    public BigDecimal $expenses;

    /** What was sold or used from stock, at what it cost. */
    public BigDecimal $goods;

    public BigDecimal $unbilled;

    public int $seconds = 0;

    /** Time of people with no hourly cost set on that day. */
    public int $uncosted = 0;

    public function __construct(public readonly ?int $projectId, public readonly ?int $clientId)
    {
        $this->revenue = $this->labor = $this->expenses = $this->goods = $this->unbilled = BigDecimal::zero();
    }
}
