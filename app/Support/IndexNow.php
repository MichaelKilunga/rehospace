<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * IndexNow: tells Bing, Yandex, Seznam and other engines about a new page the moment it goes live
 * (Google reads the sitemap). Owner switch "indexnow". The key is public by design: it is served at /{key}.txt.
 */
class IndexNow
{
    public static function key(): string
    {
        $key = (string) Setting::get('seo.indexnow_key');
        if ($key === '') {
            $key = bin2hex(random_bytes(16));
            Setting::put('seo.indexnow_key', $key);
        }

        return $key;
    }

    /** @param string[] $urls */
    public static function submit(array $urls): bool
    {
        $urls = array_values(array_unique(array_filter($urls)));
        if (! $urls || ! Setting::enabled('indexnow')) {
            return false;
        }
        $site = rtrim(config('site.url'), '/');
        try {
            $res = Http::timeout(10)->acceptJson()->post('https://api.indexnow.org/indexnow', [
                'host' => parse_url($site, PHP_URL_HOST),
                'key' => self::key(),
                'keyLocation' => $site.'/'.self::key().'.txt',
                'urlList' => $urls,
            ]);
            $ok = $res->successful();
        } catch (Throwable $e) {
            $ok = false;
        }
        AuditLog::record('seo.indexnow', null, ['urls' => count($urls), 'ok' => $ok]);

        return $ok;
    }
}
