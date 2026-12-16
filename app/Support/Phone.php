<?php

namespace App\Support;

/** Tanzanian mobile numbers, stored as 255XXXXXXXXX (the licence servers use the same form). */
class Phone
{
    /** Neighbours whose numbers a lead may carry (with the country code). SMS and payments stay Tanzanian. */
    public const COUNTRIES = [
        'TZ' => ['Tanzania', '255', '/^255[67]\d{8}$/'],
        'KE' => ['Kenya', '254', '/^254[17]\d{8}$/'],
        'UG' => ['Uganda', '256', '/^2567\d{8}$/'],
        'RW' => ['Rwanda', '250', '/^2507\d{8}$/'],
        'BI' => ['Burundi', '257', '/^257[67]\d{7}$/'],
        'CD' => ['DR Congo', '243', '/^243[89]\d{8}$/'],
        'SS' => ['South Sudan', '211', '/^2119\d{8}$/'],
    ];

    public static function normalise(?string $raw): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $raw);
        if ($d === '') {
            return null;
        }
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        }
        if (str_starts_with($d, '0') && strlen($d) === 10) {
            $d = '255'.substr($d, 1);
        } elseif (strlen($d) === 9 && in_array($d[0], ['6', '7'], true)) {
            $d = '255'.$d;
        }

        return preg_match('/^255[67]\d{8}$/', $d) ? $d : null;
    }

    /** A Tanzanian number in any form, or a neighbour's number written with its country code. For leads only. */
    public static function international(?string $raw): ?string
    {
        if ($tz = self::normalise($raw)) {
            return $tz;
        }
        $d = preg_replace('/^00/', '', preg_replace('/\D+/', '', (string) $raw));
        $d = preg_replace('/^(254|256|250|257|243|211)0/', '$1', $d);   // +254 0712...: the 0 is not dialled

        return self::country($d) ? $d : null;
    }

    public static function country(?string $phone): ?string
    {
        foreach (self::COUNTRIES as $code => [, , $rule]) {
            if (preg_match($rule, (string) $phone)) {
                return $code;
            }
        }

        return null;
    }

    public static function pretty(string $p): string
    {
        return '+'.substr($p, 0, 3).' '.substr($p, 3, 3).' '.substr($p, 6, 3).' '.substr($p, 9);
    }
}
