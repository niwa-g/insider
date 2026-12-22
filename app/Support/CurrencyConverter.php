<?php

namespace App\Support;

use InvalidArgumentException;

class CurrencyConverter
{
    public const LKR = 'LKR';

    public const USD = 'USD';

    /** @return list<string> */
    public static function entryCurrencies(): array
    {
        return [self::LKR, self::USD];
    }

    /**
     * @return array{amount: float, fx_rate: float}
     */
    public static function convert(float $amount, string $from, string $to, ?float $usdLkrRate): array
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if (! in_array($from, self::entryCurrencies(), true)) {
            throw new InvalidArgumentException("Unsupported currency [{$from}].");
        }

        if ($from === $to) {
            return [
                'amount' => round($amount, 2),
                'fx_rate' => 1.0,
            ];
        }

        if (! in_array($to, self::entryCurrencies(), true)) {
            throw new InvalidArgumentException("Base currency [{$to}] must be LKR or USD.");
        }

        if ($usdLkrRate === null || $usdLkrRate <= 0) {
            throw new InvalidArgumentException('Set the USD to LKR rate in company settings.');
        }

        $converted = $from === self::USD && $to === self::LKR
            ? $amount * $usdLkrRate
            : $amount / $usdLkrRate;

        return [
            'amount' => round($converted, 2),
            'fx_rate' => round($usdLkrRate, 6),
        ];
    }
}
