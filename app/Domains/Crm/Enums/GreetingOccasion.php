<?php

namespace App\Domains\Crm\Enums;

enum GreetingOccasion: string
{
    case NewYear = 'new_year';

    public function label(): string
    {
        return match ($this) {
            self::NewYear => 'New Year',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $occasion) => [$occasion->value => $occasion->label()])
            ->all();
    }
}
