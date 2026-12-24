<?php

namespace App\Domains\Finance\Enums;

enum CreditNoteKind: string
{
    case Client = 'client';
    case Vendor = 'vendor';

    public function label(): string
    {
        return match ($this) {
            self::Client => 'Client credit note',
            self::Vendor => 'Vendor credit note',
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
