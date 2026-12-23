<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Services\Sms;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Six-digit SMS codes for RehoSpace accounts: 10 minutes, 5 tries, 3 codes an hour per number,
 * and a cap on codes per hour for the whole site (the same limits as the Familia sign-in).
 */
class SmsCode
{
    public const MINUTES = 10;

    public const MAX_TRIES = 5;

    /** @return string|null an error to show, or null when the code was sent */
    public static function send(Sms $sms, string $purpose, string $phone, bool $sw): ?string
    {
        $perPhone = "account-phone:$phone";
        if (RateLimiter::tooManyAttempts($perPhone, 3)) {
            return $sw ? 'Umeomba code mara nyingi. Subiri saa moja kisha ujaribu tena.' : 'Too many codes for this number. Wait an hour and try again.';
        }
        if (RateLimiter::tooManyAttempts('account-sms-all', (int) config('hub.accounts.codes_per_hour', 120))) {
            AuditLog::record('account.code_capped');

            return $sw ? 'Tumepokea maombi mengi kwa sasa. Jaribu tena baadaye kidogo.' : 'We are getting many requests right now. Please try again a little later.';
        }
        RateLimiter::hit($perPhone, 3600);
        RateLimiter::hit('account-sms-all', 3600);

        $code = (string) random_int(100000, 999999);
        Cache::put(self::key($purpose, $phone), ['hash' => self::hash($code), 'tries' => 0], now()->addMinutes(self::MINUTES));
        $text = $sw
            ? "RehoSpace: code yako ya kuingia ni $code. Inatumika dakika ".self::MINUTES.'. Usimpe mtu yeyote, hata mfanyakazi wetu.'
            : "RehoSpace: your sign-in code is $code. Valid for ".self::MINUTES.' minutes. Do not share it with anyone, not even our staff.';
        $sms->send($phone, $text, "account-$purpose-".substr(hash('sha256', $phone), 0, 10).'-'.now()->timestamp);

        return null;
    }

    /** 'ok', 'wrong' (try again) or 'dead' (expired or too many tries: start again). */
    public static function check(string $purpose, string $phone, string $code): string
    {
        $key = self::key($purpose, $phone);
        $entry = Cache::get($key);
        if (! $entry) {
            return 'dead';
        }
        if (hash_equals($entry['hash'], self::hash(preg_replace('/\D+/', '', $code)))) {
            Cache::forget($key);

            return 'ok';
        }
        $entry['tries']++;
        if ($entry['tries'] >= self::MAX_TRIES) {
            Cache::forget($key);

            return 'dead';
        }
        Cache::put($key, $entry, now()->addMinutes(self::MINUTES));

        return 'wrong';
    }

    private static function key(string $purpose, string $phone): string
    {
        return "account-code:$purpose:".hash('sha256', $phone);
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
