<?php

namespace App\Domain\Erp\Enums;

enum ExpenseStatus: string
{
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    // Approved, and paid back to the person who spent it.
    case Reimbursed = 'reimbursed';

    /**
     * Counted as a cost.
     */
    public function counts(): bool
    {
        return $this === self::Approved || $this === self::Reimbursed;
    }

    /**
     * @return list<string>
     */
    public static function counted(): array
    {
        return [self::Approved->value, self::Reimbursed->value];
    }
}
