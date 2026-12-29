<?php

namespace App\Domain\Erp\Enums;

/**
 * How far a possible client has come.
 */
enum LeadStage: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Interested = 'interested';
    case Quoted = 'quoted';
    case Won = 'won';
    case Lost = 'lost';

    public function isOpen(): bool
    {
        return $this !== self::Won && $this !== self::Lost;
    }

    /**
     * @return list<string>
     */
    public static function open(): array
    {
        return [self::New->value, self::Contacted->value, self::Interested->value, self::Quoted->value];
    }
}
