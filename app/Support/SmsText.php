<?php

namespace App\Support;

/** SMS length rules: GSM-7 is 160 characters (153 per part when split); anything else (emoji, some accents) is 70 (67). */
class SmsText
{
    private const GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    private const GSM_EXT = '^{}\\[~]|€';

    public static function stopLine(string $lang): string
    {
        return $lang === 'en' ? 'To stop: rehospace.com/stop' : 'Kuacha: rehospace.com/acha';
    }

    public static function isGsm(string $text): bool
    {
        foreach (mb_str_split($text) as $c) {
            if (! str_contains(self::GSM, $c) && ! str_contains(self::GSM_EXT, $c)) {
                return false;
            }
        }

        return true;
    }

    /** Characters as the network counts them (GSM extension characters count twice). */
    public static function length(string $text): int
    {
        if (! self::isGsm($text)) {
            return mb_strlen($text);
        }
        $n = 0;
        foreach (mb_str_split($text) as $c) {
            $n += str_contains(self::GSM_EXT, $c) ? 2 : 1;
        }

        return $n;
    }

    public static function parts(string $text): int
    {
        $len = self::length($text);
        [$one, $many] = self::isGsm($text) ? [160, 153] : [70, 67];

        return $len <= $one ? 1 : (int) ceil($len / $many);
    }
}
