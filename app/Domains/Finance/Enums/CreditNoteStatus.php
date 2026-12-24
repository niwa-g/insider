<?php

namespace App\Domains\Finance\Enums;

enum CreditNoteStatus: string
{
    case Applied = 'applied';
    case Refunded = 'refunded';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Applied => 'Applied',
            self::Refunded => 'Refunded',
            self::Void => 'Void',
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
