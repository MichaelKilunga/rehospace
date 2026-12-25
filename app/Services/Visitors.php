<?php

namespace App\Services;

use App\Http\Controllers\GoController;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Visit;
use App\Models\VisitPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Who visits the public site (switch "visitors"): place, source, device, pages and time.
 * Nothing is stored on the visitor's device and no address is kept, only a scrambled form of
 * address + browser, so numbers of people are estimates. Place comes from Cloudflare's headers.
 */
class Visitors
{
    public const TZ = 'Africa/Dar_es_Salaam';

    public const GAP_MINUTES = 30;

    public const KEEP_MONTHS = 12;      // the privacy page promises this

    public const KEEP_VISITOR_DAYS = 100;

    public const BOTS = '/(?<!cu)bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp\/|telegram|curl|wget|python|monitor|headless|lighthouse/i';

    /** Robots by name: pattern => [name, kind]. The first match wins. */
    public const ROBOTS = [
        'Googlebot|Google-|GoogleOther|AdsBot' => ['Google', 'Search engine'], 'bingbot|BingPreview' => ['Bing', 'Search engine'], 'Yandex' => ['Yandex', 'Search engine'],
        'DuckDuck' => ['DuckDuckGo', 'Search engine'], 'Applebot' => ['Apple', 'Search engine'], 'Baidu' => ['Baidu', 'Search engine'], 'PetalBot' => ['Petal (Huawei)', 'Search engine'],
        'GPTBot|OAI-SearchBot|ChatGPT' => ['ChatGPT', 'AI'], 'ClaudeBot|Claude-|anthropic' => ['Claude', 'AI'], 'Perplexity' => ['Perplexity', 'AI'], 'CCBot' => ['Common Crawl', 'AI'],
        'Bytespider|TikTokSpider' => ['TikTok / ByteDance', 'AI'], 'Amazonbot' => ['Amazon', 'AI'], 'meta-external|facebookexternalhit|facebookcatalog' => ['Facebook', 'Link preview'],
        'WhatsApp\/' => ['WhatsApp', 'Link preview'], 'Telegram' => ['Telegram', 'Link preview'], 'Twitterbot' => ['X (Twitter)', 'Link preview'], 'LinkedInBot' => ['LinkedIn', 'Link preview'],
        'Pinterest' => ['Pinterest', 'Link preview'], 'Slackbot|Discordbot' => ['Slack / Discord', 'Link preview'],
        'Ahrefs' => ['Ahrefs', 'SEO tool'], 'Semrush' => ['Semrush', 'SEO tool'], 'MJ12bot' => ['Majestic', 'SEO tool'], 'DotBot|rogerbot' => ['Moz', 'SEO tool'],
        'monitor|UptimeRobot|Pingdom' => ['Uptime checks', 'Monitoring'], 'headless|lighthouse' => ['Automated browser', 'Program'],
        'curl|wget|python|go-http|java\/|okhttp|node-fetch|axios|libwww' => ['Scripts and scanners', 'Program'],
    ];

    public const SOURCES = [
        'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'whatsapp' => 'WhatsApp', 'google' => 'Google',
        'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'threads' => 'Threads', 'pinterest' => 'Pinterest', 'x' => 'X (Twitter)',
        'search' => 'Other search engines', 'ours' => 'Our other sites', 'website' => 'Other websites', 'direct' => 'Direct or unknown',
    ];

    private const HOSTS = [
        'facebook' => 'facebook\.com|fb\.com|fb\.me|messenger\.com', 'instagram' => 'instagram\.com', 'tiktok' => 'tiktok\.com',
        'whatsapp' => 'whatsapp\.com|wa\.me', 'google' => 'google\.[a-z.]+', 'youtube' => 'youtube\.com|youtu\.be',
        'linkedin' => 'linkedin\.com|lnkd\.in', 'threads' => 'threads\.(net|com)', 'pinterest' => 'pinterest\.[a-z.]+|pin\.it',
        'x' => 't\.co|twitter\.com|x\.com', 'search' => 'bing\.com|duckduckgo\.com|search\.yahoo\.com|yandex\.[a-z]+|ecosia\.org',
        'ours' => 'rehopos\.com|pillpointone\.com|rehospace\.com|skylinksolutions\.co\.tz',
    ];

    /** The script tag for a public page, or nothing: switch off, admin preview, the owner or staff. */
    public static function tag(string $page): string
    {
        $r = request();
        if (! Setting::enabled('visitors') || $r->is('admin', 'admin/*')
            || ($r->hasSession() && ($r->session()->get('owner') === true || $r->session()->has('staff_id')))) {
            return '';
        }
        $route = $r->route();
        $post = $r->query('ref') ?: $r->cookie(GoController::COOKIE);
        if ($page === '404') {
            $path = '404';
        } elseif ($route && $r->is('p/*')) {
            $path = $r->path();
            $post = $route->parameter('code');
        } elseif ($route && array_intersect(array_keys($route->parameters()), ['token', 'code', 'reference', 'id', 'sig'])) {
            $path = $route->uri();      // personal links are kept as their pattern, never their code
        } else {
            $path = trim($r->path(), '/');
        }
        $post = is_string($post) && preg_match('/^[A-Za-z0-9]{2,16}$/', $post) ? strtoupper($post) : '';

        return '<script src="/js/visit.js?v='.substr(md5_file(public_path('js/visit.js')), 0, 8).'" data-page="'.e('/'.$path).'" data-post="'.e($post).'" defer></script>'."\n";
    }

    public static function counts(Request $r): bool
    {
        return ! self::isRobot((string) $r->userAgent()) && Setting::enabled('visitors');
    }

    public static function isRobot(string $ua): bool
    {
        return trim($ua) === '' || preg_match(self::BOTS, $ua) || preg_match('/go-http|java\/|okhttp|node-fetch|axios|libwww|meta-external|Google-|GoogleOther|ChatGPT/i', $ua);
    }

    /** One more page opened by a robot today. Only its name is kept. */
    public static function robot(Request $r, ?string $name = null, string $kind = 'Program'): void
    {
        $ua = (string) $r->userAgent();
        if (! Setting::enabled('visitors') || (str_contains($ua, 'curl') && in_array($r->ip(), ['127.0.0.1', '::1'], true))) {
            return;      // our own server's health checks
        }
        if (! $name) {
            [$name, $kind] = trim($ua) === '' ? ['No name given', 'Program'] : ['Other robots', 'Other'];
            foreach (self::ROBOTS as $rx => $is) {
                if (preg_match('/'.$rx.'/i', $ua)) {
                    [$name, $kind] = $is;
                    break;
                }
            }
        }
        DB::table('robot_hits')->upsert([['day' => now()->timezone(self::TZ)->toDateString(), 'name' => $name, 'kind' => $kind, 'n' => 1]], ['day', 'name'], ['n' => DB::raw('robot_hits.n + 1')]);
    }

    public static function visitorOf(Request $r): string
    {
        return substr(hash_hmac('sha256', $r->ip().'|'.$r->userAgent(), 'visitor'.config('app.key')), 0, 32);
    }

    public static function current(Request $r): ?Visit
    {
        return Visit::where('visitor', self::visitorOf($r))->where('last_at', '>=', now()->subMinutes(self::GAP_MINUTES))->latest('id')->first();
    }

    /** A page was opened. */
    public static function open(Request $r, array $d): void
    {
        if (VisitPage::where('view_key', $d['k'])->exists()) {
            return;
        }
        DB::transaction(function () use ($r, $d) {
            $visit = self::current($r);
            $now = now();
            if (! $visit) {
                $local = $now->copy()->timezone(self::TZ);
                [$source, $host] = self::source((string) ($d['via'] ?? ''), (string) ($d['from'] ?? ''), (string) $r->userAgent());
                $post = strtoupper((string) ($d['post'] ?? ''));
                $visit = Visit::create([
                    'visitor' => self::visitorOf($r), 'day' => $local->toDateString(), 'hour' => $local->hour, 'started_at' => $now, 'last_at' => $now,
                    'source' => $source, 'source_host' => $host, 'post_code' => $post !== '' && Post::where('code', $post)->exists() ? $post : null,
                    'landing' => $d['page'], 'exit_page' => $d['page'],
                ] + self::place($r) + self::device((string) $r->userAgent()));
            }
            VisitPage::create(['visit_id' => $visit->id, 'view_key' => $d['k'], 'page' => $d['page'], 'created_at' => $now]);
            Visit::whereKey($visit->id)->update(['pages' => DB::raw('pages + 1'), 'exit_page' => $d['page'], 'last_at' => $now]);
        });
    }

    /** Seconds spent on a page so far, and whether WhatsApp or Call was tapped. */
    public static function time(array $d): void
    {
        DB::transaction(function () use ($d) {
            $view = VisitPage::where('view_key', $d['k'])->lockForUpdate()->first();
            if (! $view || $view->created_at->lt(now()->subHours(12))) {
                return;
            }
            // Never more than the time that has really passed since the page opened.
            $s = min((int) ($d['s'] ?? 0), 3600, (int) abs(now()->diffInSeconds($view->created_at)) + 5);
            $more = max(0, $s - $view->seconds);
            if ($more) {
                $view->update(['seconds' => $s]);
            }
            Visit::whereKey($view->visit_id)->update(array_filter([
                'last_at' => now(), 'seconds' => $more ? DB::raw('seconds + '.$more) : null,
                'whatsapp' => ($d['a'] ?? '') === 'whatsapp' ?: null, 'called' => ($d['a'] ?? '') === 'call' ?: null,
                'human' => (! empty($d['h']) || ! empty($d['a'])) ?: null,
            ]));
        });
    }

    /** The visitor left a number (contact form, download): mark the visit. */
    public static function markLead(Request $r): void
    {
        if (self::counts($r) && ! $r->is('admin', 'admin/*', 'api/*')) {
            self::current($r)?->update(['left_number' => true, 'human' => true]);
        }
    }

    public static function prune(): void
    {
        $old = now()->subMonths(self::KEEP_MONTHS);
        VisitPage::where('created_at', '<', $old)->delete();
        Visit::where('started_at', '<', $old)->delete();
        DB::table('robot_hits')->where('day', '<', $old->toDateString())->delete();
        Visit::where('started_at', '<', now()->subDays(self::KEEP_VISITOR_DAYS))->where('visitor', '!=', '')->update(['visitor' => '']);
    }

    /** Country is always sent by Cloudflare; the city only once "Add visitor location headers" is on there. */
    private static function place(Request $r): array
    {
        $country = strtoupper((string) $r->header('CF-IPCountry'));
        $city = trim((string) $r->header('CF-IPCity'));
        if ($city !== '' && ! mb_check_encoding($city, 'UTF-8')) {
            $city = mb_convert_encoding($city, 'UTF-8', 'ISO-8859-1');
        }

        return [
            'country' => $r->isFromTrustedProxy() && preg_match('/^[A-Z]{2}$/', $country) && $country !== 'XX' ? $country : null,
            'city' => $r->isFromTrustedProxy() && $city !== '' ? mb_substr(strip_tags($city), 0, 80) : null,
        ];
    }

    public static function device(string $ua): array
    {
        $system = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/', $ua) => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Linux'), str_contains($ua, 'CrOS') => 'Linux',
            default => 'Other',
        };
        $device = match (true) {
            str_contains($ua, 'iPad'), $system === 'Android' && ! str_contains($ua, 'Mobile') => 'Tablet',
            $system === 'iOS', $system === 'Android', str_contains($ua, 'Mobile') => 'Phone',
            default => 'Computer',
        };

        return ['device' => $device, 'system' => $system];
    }

    /** [source, host]: the platform named in our own link first, then the page they came from, then the app they are in. */
    public static function source(string $via, string $from, string $ua): array
    {
        $via = strtolower($via);
        $via = ['fb' => 'facebook', 'ig' => 'instagram', 'twitter' => 'x', 'wa' => 'whatsapp'][$via] ?? $via;
        if (isset(self::SOURCES[$via])) {
            return [$via, null];
        }
        $host = strtolower((string) parse_url($from, PHP_URL_HOST));
        if (str_starts_with($from, 'android-app://')) {      // com.facebook.katana => katana.facebook.com
            $host = implode('.', array_reverse(explode('.', $host)));
        }
        $host = preg_replace('/^www\./', '', $host);
        if (in_array($host, ['', 'rehospace.com', parse_url((string) config('site.url'), PHP_URL_HOST)], true)) {
            foreach (['instagram' => '/Instagram/', 'facebook' => '/FBAN|FBAV|FB_IAB/', 'tiktok' => '/musical_ly|BytedanceWebview|TikTok/i', 'linkedin' => '/LinkedInApp/'] as $s => $rx) {
                if (preg_match($rx, $ua)) {
                    return [$s, null];
                }
            }

            return ['direct', null];
        }
        foreach (self::HOSTS as $s => $rx) {
            if (preg_match('/(^|\.)('.$rx.')$/', $host)) {
                return [$s, mb_substr($host, 0, 80)];
            }
        }

        return ['website', mb_substr($host, 0, 80)];
    }

    public static function countryName(?string $code): string
    {
        return $code === null || $code === '' ? 'Unknown' : ($code === 'T1' ? 'Hidden (Tor)' : (\Locale::getDisplayRegion('-'.$code, 'en') ?: $code));
    }

    public static function clock(float|int|null $s): string
    {
        $s = (int) round((float) $s);

        return $s < 60 ? $s.' s' : ($s < 3600 ? intdiv($s, 60).' min '.($s % 60).' s' : intdiv($s, 3600).' h '.intdiv($s % 3600, 60).' min');
    }
}
