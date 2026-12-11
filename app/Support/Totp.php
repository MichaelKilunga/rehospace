<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

/**
 * Authenticator-app codes (RFC 6238: SHA-1, 30 s, 6 digits), the owner's second sign-in step.
 * The secret is stored encrypted; recovery codes only as hashes. A code works once (replay guard).
 */
class Totp
{
    public const SECRET = 'owner.totp_secret';
    public const RECOVERY = 'owner.totp_recovery';
    public const LAST_STEP = 'owner.totp_last_step';

    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function enabled(): bool
    {
        return (string) Setting::get(self::SECRET) !== '';
    }

    public static function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($chunk) => self::B32[bindec(str_pad($chunk, 5, '0'))], str_split($bits, 5)));
    }

    public static function decode(string $b32): string
    {
        $bits = '';
        foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32))) as $c) {
            $bits .= str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
    }

    /** The code for a raw key at a 30-second step. */
    public static function at(string $key, int $step, int $digits = 6): string
    {
        $h = hash_hmac('sha1', pack('J', $step), $key, true);
        $o = ord($h[19]) & 0xf;
        $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);

        return str_pad((string) ($n % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /** Step that matches the code (one step of clock drift either way), or null. */
    public static function match(string $b32, string $code, ?int $now = null): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return null;
        }
        $key = self::decode($b32);
        $step = intdiv($now ?? time(), 30);
        foreach ([0, -1, 1] as $d) {
            if (hash_equals(self::at($key, $step + $d), $code)) {
                return $step + $d;
            }
        }

        return null;
    }

    public static function uri(string $b32, string $account): string
    {
        return 'otpauth://totp/'.rawurlencode('RehoSpace Admin:'.$account).'?secret='.$b32.'&issuer=RehoSpace%20Admin&algorithm=SHA1&digits=6&period=30';
    }

    /** Check the owner's code: authenticator code (once per step) or an unused recovery code. */
    public static function check(string $input): ?string
    {
        $secret = (string) Setting::get(self::SECRET);
        if ($secret === '') {
            return null;
        }
        $step = self::match(Crypt::decryptString($secret), $input);
        if ($step !== null) {
            if ($step <= (int) Setting::get(self::LAST_STEP, 0)) {
                return null; // already used
            }
            Setting::put(self::LAST_STEP, $step);

            return 'app';
        }
        $clean = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $input));
        $codes = json_decode((string) Setting::get(self::RECOVERY, '[]'), true) ?: [];
        foreach ($codes as $i => $hash) {
            if (strlen($clean) === 10 && Hash::check($clean, $hash)) {
                unset($codes[$i]);
                Setting::put(self::RECOVERY, json_encode(array_values($codes)));

                return 'recovery';
            }
        }

        return null;
    }

    /** @return string[] new recovery codes, shown once; only their hashes are stored */
    public static function newRecoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < 8; $i++) {
            $plain[] = strtolower(substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 10));
        }
        Setting::put(self::RECOVERY, json_encode(array_map(fn ($c) => Hash::make($c), $plain)));

        return array_map(fn ($c) => substr($c, 0, 5).'-'.substr($c, 5), $plain);
    }

    public static function recoveryLeft(): int
    {
        return count(json_decode((string) Setting::get(self::RECOVERY, '[]'), true) ?: []);
    }

    public static function enable(string $b32, int $usedStep): array
    {
        Setting::put(self::SECRET, Crypt::encryptString($b32));
        Setting::put(self::LAST_STEP, $usedStep); // the code used to confirm cannot be reused

        return self::newRecoveryCodes();
    }

    public static function disable(): void
    {
        Setting::put(self::SECRET, '');
        Setting::put(self::RECOVERY, '[]');
    }
}
