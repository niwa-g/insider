<?php

namespace App\Domains\Finance\Enums;

enum ReimbursementStatus: string
{
    case Open = 'open';
    case Settled = 'settled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Settled => 'Settled',
        };
    }
}
