<?php

namespace App\Support;

use ResourceBundle;

class Countries
{
    /** @var array<string, string>|null */
    private static ?array $options = null;

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        if (self::$options !== null) {
            return self::$options;
        }

        $excluded = ['EU', 'EZ', 'UN', 'QO', 'XA', 'XB', 'ZZ'];
        $countries = [];
        $bundle = ResourceBundle::create('en', 'ICUDATA-region')['Countries'];

        foreach ($bundle as $code => $name) {
            $code = (string) $code;

            if (strlen($code) !== 2 || ! ctype_alpha($code) || in_array($code, $excluded, true)) {
                continue;
            }

            $countries[$code] = (string) $name;
        }

        asort($countries, SORT_NATURAL | SORT_FLAG_CASE);

        return self::$options = $countries;
    }

    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $options = self::options();
        $upper = strtoupper($value);

        if (isset($options[$upper])) {
            return $upper;
        }

        foreach ($options as $code => $name) {
            if (strcasecmp($name, $value) === 0) {
                return $code;
            }
        }

        return $value;
    }

    public static function label(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $code = self::normalize($value);

        return self::options()[$code] ?? $value;
    }
}
