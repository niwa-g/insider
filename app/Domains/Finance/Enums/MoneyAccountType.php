<?php

namespace App\Domains\Finance\Enums;

enum MoneyAccountType: string
{
    case Bank = 'bank';
    case Cash = 'cash';
    case Personal = 'personal';

    public function label(): string
    {
        return match ($this) {
            self::Bank => 'Company bank',
            self::Cash => 'Cash',
            self::Personal => 'Personal',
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
