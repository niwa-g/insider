<?php

namespace App\Domains\Finance\Enums;

enum BillLineAllocation: string
{
    case Service = 'service';
    case Overhead = 'overhead';
    case Unallocated = 'unallocated';

    public function label(): string
    {
        return match ($this) {
            self::Service => 'Client service',
            self::Overhead => 'Internal overhead',
            self::Unallocated => 'Unallocated',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
