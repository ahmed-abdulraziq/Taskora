<?php

namespace App\Domain\Erp\Enums;

/**
 * The sets of dated rates payroll works with: the insurance a contract
 * follows, and Egypt's salary tax.
 */
enum PayrollScheme: string
{
    /** A Saudi whose insurance began before 3 July 2024. */
    case SaudiBefore = 'sa_before';
    /** A Saudi first insured on or after 3 July 2024. */
    case SaudiNew = 'sa_new';
    /** Anyone else working in Saudi Arabia. */
    case SaudiForeign = 'sa_foreign';
    case EgyptInsurance = 'eg_insurance';
    case EgyptTax = 'eg_tax';

    /** The countries whose rates come ready. */
    public const COUNTRIES = ['SA', 'EG'];

    public function country(): string
    {
        return strtoupper(substr($this->value, 0, 2));
    }

    public function isTax(): bool
    {
        return $this === self::EgyptTax;
    }

    /**
     * @return list<self>
     */
    public static function of(?string $country): array
    {
        return array_values(array_filter(self::cases(), fn (self $scheme) => $scheme->country() === $country));
    }

    /**
     * The insurances a contract can follow.
     *
     * @return list<self>
     */
    public static function insurances(?string $country): array
    {
        return array_values(array_filter(self::of($country), fn (self $scheme) => ! $scheme->isTax()));
    }
}
