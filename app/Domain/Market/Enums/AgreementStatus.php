<?php

namespace App\Domain\Market\Enums;

enum AgreementStatus: string
{
    // The company's terms, waiting for the freelancer.
    case Proposed = 'proposed';
    case Active = 'active';
    // Waiting for the company to accept the work or ask for changes.
    case Delivered = 'delivered';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * While the freelancer works, and has their place in the project.
     *
     * @return list<self>
     */
    public static function running(): array
    {
        return [self::Active, self::Delivered];
    }

    public function isRunning(): bool
    {
        return in_array($this, self::running(), true);
    }
}
