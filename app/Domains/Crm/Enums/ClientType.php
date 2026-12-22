<?php

namespace App\Domains\Crm\Enums;

enum ClientType: string
{
    case Company = 'company';
    case Internal = 'internal';
    case Enterprise = 'enterprise';
    case Smb = 'smb';
    case Startup = 'startup';

    public function label(): string
    {
        return match ($this) {
            self::Company => 'Company',
            self::Internal => 'Internal',
            self::Enterprise => 'Enterprise',
            self::Smb => 'SMB',
            self::Startup => 'Startup',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type) => [$type->value => $type->label()])
            ->all();
    }
}
