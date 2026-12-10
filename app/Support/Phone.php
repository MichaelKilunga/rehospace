<?php

namespace App\Support;

/** Tanzanian mobile numbers, stored as 255XXXXXXXXX (the licence servers use the same form). */
class Phone
{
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

    public static function pretty(string $p): string
    {
        return '+'.substr($p, 0, 3).' '.substr($p, 3, 3).' '.substr($p, 6, 3).' '.substr($p, 9);
    }
}
