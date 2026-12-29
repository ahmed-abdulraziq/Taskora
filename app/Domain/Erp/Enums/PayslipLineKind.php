<?php

namespace App\Domain\Erp\Enums;

/**
 * What a payslip's line is, in the order they show. Amounts are never
 * negative: the kind says which way one goes.
 */
enum PayslipLineKind: string
{
    case Basic = 'basic';
    case Housing = 'housing';
    case Transport = 'transport';
    case Other = 'other';
    case Overtime = 'overtime';
    case Addition = 'addition';
    case Absence = 'absence';
    case UnpaidLeave = 'unpaid_leave';
    case SickLeave = 'sick_leave';
    case Insurance = 'insurance';
    case Tax = 'tax';
    case Levy = 'levy';
    case Advance = 'advance';
    case Deduction = 'deduction';
    case EmployerInsurance = 'employer_insurance';

    /**
     * @return 'earning'|'deduction'|'employer'
     */
    public function side(): string
    {
        return match ($this) {
            self::Basic, self::Housing, self::Transport, self::Other, self::Overtime, self::Addition => 'earning',
            // On top of the pay: the company's, and not off the person's.
            self::EmployerInsurance => 'employer',
            default => 'deduction',
        };
    }

    /** Written by hand, so working the payslip out again leaves it. */
    public function isManual(): bool
    {
        return $this === self::Addition || $this === self::Deduction;
    }
}
