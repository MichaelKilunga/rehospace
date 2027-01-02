<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\SitePageVersion;
use Illuminate\Support\Facades\Cache;

/**
 * Renders the hand-written public pages exactly as _src/build.sh did: the head
 * partial, the page body and the footer partial of one language, with literal
 * {{PLACEHOLDER}} replacement. New Blade pages (blog, downloads) reuse the same
 * head and footer through wrap(), so the whole site keeps one look.
 */
class SitePage
{
    /** Draft copies used by the admin preview: "pages/en/about.html" => html (never set on public requests). */
    public static array $overrides = [];

    /** Title/description of a draft being previewed: [title, description]. */
    public static ?array $metaOverride = null;

    public static function exists(string $lang, string $page): bool
    {
        return isset(config('site.pages')[$lang][$page]);
    }

    /** One of the original pages, byte-for-byte as build.sh produced it. */
    public static function render(string $lang, string $page): string
    {
        [$title, $desc] = config("site.pages.$lang.$page");
        $live = self::live($lang, $page);
        $meta = self::$metaOverride ?? [$live['title'] ?? null, $live['description'] ?? null];
        if ((string) $meta[0] !== '') {
            $title = e($meta[0]);
        }
        if ((string) $meta[1] !== '') {
            $desc = e($meta[1]);
        }
        $body = self::read("pages/$lang/$page.html");

        // Pages with their own address in each language (/solutions/shop, /sw/suluhisho/duka).
        if ($paths = config('site.paths')[$page] ?? null) {
            return self::twins(self::assemble($lang, $paths[$lang], $title, $desc, $body, absolute: true), $lang, $paths[$lang], '/'.$paths['en'], '/sw/'.$paths['sw']);
        }

        $html = self::assemble($lang, $page, $title, $desc, $body);

        // The 404 page is served at any path, so its links must be root-absolute.
        if ($page === '404') {
            $html = preg_replace('#href="(about|products|services|agents|careers|contact)\.html#', 'href="/$1.html', $html);
            $html = str_replace('href="index.html', 'href="/', $html);
        }

        return $html;
    }

    /**
     * Wrap a Blade-rendered body in the site's head and footer.
     * $path is the clean path without language prefix, e.g. "blog/my-post".
     * $meta may set: image, image_width, image_height, image_alt, type (og:type).
     */
    public static function wrap(string $lang, string $path, string $title, string $desc, string $body, array $meta = []): string
    {
        $html = self::assemble($lang, $path, e($title), e($desc), $body, absolute: true);

        if ($meta) {
            $html = self::applyMeta($html, $meta);
        }

        return $html;
    }

    /**
     * The wrapped page as a response. $meta['en'] and $meta['sw'] (paths) name the two language
     * versions when their addresses differ, e.g. /tools and /sw/zana.
     */
    public static function response(string $lang, string $path, string $title, string $desc, string $body, array $meta = []): \Illuminate\Http\Response
    {
        $html = self::wrap($lang, $path, $title, $desc, $body, array_diff_key($meta, ['en' => 1, 'sw' => 1]));
        if (isset($meta['en'], $meta['sw'])) {
            $html = self::twins($html, $lang, $path, $meta['en'], $meta['sw']);
        }

        return response($html)->header('Content-Type', 'text/html; charset=utf-8');
    }

    /** Point the language links at the right address when the two languages use different ones. */
    private static function twins(string $html, string $lang, string $path, string $en, string $sw): string
    {
        $site = rtrim(config('site.url'), '/');
        [$wrong, $right] = $lang === 'sw' ? ["/$path", $en] : ["/sw/$path", $sw];
        $html = str_replace('href="'.$site.$wrong.'"', 'href="'.$site.$right.'"', $html);

        return str_replace('href="'.$wrong.'" hreflang', 'href="'.$right.'" hreflang', $html);
    }

    /** Public address of a page, e.g. "/sw/suluhisho/duka". */
    public static function url(string $lang, string $page): string
    {
        $p = config('site.paths')[$page][$lang] ?? ($page === 'index' ? '' : $page);

        return ($lang === 'sw' ? '/sw/' : '/').$p;
    }

    /** Any feature that needs a member account turns the sign-in on. */
    public static function signinOn(): bool
    {
        foreach (['subscribers', 'store', 'learning', 'agents', 'partners', 'talent'] as $switch) {
            if (Setting::enabled($switch)) {
                return true;
            }
        }

        return false;
    }

    private static function assemble(string $lang, string $page, string $title, string $desc, string $body, bool $absolute = false): string
    {
        $site = rtrim(config('site.url'), '/');
        $clean = $page === 'index' ? '' : $page;
        $enUrl = "$site/$clean";
        $swUrl = "$site/sw/$clean";

        if ($absolute) {
            // Pages that are not in the old flat layout (e.g. /blog/x) use root-absolute links.
            $base = '/';
            $canon = $lang === 'en' ? $enUrl : $swUrl;
            $alt = $lang === 'en' ? "/sw/$clean" : "/$clean";
        } elseif ($lang === 'en') {
            $base = '';
            $canon = $enUrl;
            $alt = "sw/$page.html";
        } else {
            $base = '../';
            $canon = $swUrl;
            $alt = "../$page.html";
        }
        if ($page === '404') {
            $base = '/';
            $alt = '/sw/';
        }

        $sw = $lang === 'sw';
        $b = $sw ? '/sw' : '';
        $familia = rescue(fn () => Setting::enabled('subscribers'), false, false);
        $on = fn (string $switch) => rescue(fn () => Setting::enabled($switch), false, false);
        $signin = rescue(fn () => self::signinOn(), false, false);
        $member = $signin && rescue(fn () => Member::current() !== null, false, false);
        $accounts = $on('accounts');
        $customer = $accounts && rescue(fn () => request()->hasSession() && \Illuminate\Support\Facades\Auth::guard('customer')->check(), false, false);

        $vars = [
            // Familia ya RehoSpace (switch "subscribers"): the menu entry for members, a band above the footer, and the learner sign-up on Careers.
            '{{NAV_FAMILIA}}' => $familia
                ? '<a href="'.$b.'/join" class="nav-item nav-link"><i class="fas fa-user-plus me-1"></i>'.($sw ? 'Jiunge Reho' : 'Join Reho').'</a>'
                : '',
            // Always in view, on phones too (outside the folded menu).
            // With RehoSpace accounts on, the button opens the customer's account (/account); otherwise Familia.
            '{{NAV_LOGIN}}' => $accounts
                ? '<a href="'.$b.'/account" class="btn btn-sm nav-login"><i class="fas '.($customer ? 'fa-user-circle' : 'fa-sign-in-alt').' me-1"></i>'
                    .($customer ? '<span class="nav-login-long">'.($sw ? 'Akaunti yangu' : 'My account').'</span>' : ($sw ? 'Ingia' : 'Sign in')).'</a>'
                : ($signin
                ? '<a href="'.$b.'/familia" class="btn btn-sm nav-login"><i class="fas '.($member ? 'fa-user-circle' : 'fa-sign-in-alt').' me-1"></i>'
                    .($member ? ($sw ? 'Akaunti' : 'Account') : ($sw ? 'Ingia' : 'Sign in')).'</a>'
                : ''),
            // "Resources" ("Jifunze"): blog, videos, tools and learning, each only while its switch is on. No menu at all when none is.
            '{{NAV_RESOURCES}}' => self::resourcesMenu($lang, $on),
            // Not shown to someone who is already a member.
            '{{JOIN_BAND}}' => $familia && ! $member
                ? '<div class="join-band"><p><strong>'.($sw ? 'Jiunge na Familia ya RehoSpace' : 'Join the RehoSpace Family').'</strong>'
                    .($sw ? 'Habari, ofa na mafunzo kwa SMS. Acha wakati wowote.' : 'News, offers and learning by SMS. Stop any time.').'</p>'
                    .'<a href="'.$b.'/join" class="btn btn-brand"><i class="fas fa-user-plus me-2"></i>'.($sw ? 'Jiunge bure' : 'Join free').'</a></div>'
                : '',
            '{{LEARNER_BAND}}' => $familia
                ? '    <section class="section pb-0"><div class="container"><div class="join-band" style="background:var(--rs-lilac,#F3EEFB);border-color:var(--rs-lilac-2,#E4DAF7)"><p style="color:var(--rs-text,#3d3550)"><strong style="color:var(--rs-purple,#3B1D6E)">'
                    .($sw ? 'Jifunze nasi bure kwa SMS' : 'Learn with us by SMS, free').'</strong>'
                    .($sw ? 'Pokea masomo mafupi na taarifa za nafasi za field na internship zinapofunguliwa.' : 'Get short lessons and news of field and internship openings as they open.').'</p>'
                    .'<a href="'.$b.'/join?learner=1" class="btn btn-brand"><i class="fas fa-graduation-cap me-2"></i>'.($sw ? 'Jiunge kama mwanafunzi' : 'Join as a learner').'</a></div></div></section>'
                : '',
            // Switches "payments_campaign", "tools" and "videos": bands and links that appear only while they are on.
            '{{PAY_BAND}}' => $on('payments_campaign')
                ? '<a class="notice-band" href="'.($sw ? '/sw/malipo-kidijitali' : '/digital-payments').'"><i class="fas fa-circle-info"></i><span><strong>'.($sw ? 'Malipo ya kidijitali: je, yanakuhusu?' : 'Digital payments: does the new rule apply to you?').'</strong> '.($sw ? 'Angalia kwa sekunde 10.' : 'Check in 10 seconds.').'</span><i class="fas fa-arrow-right"></i></a>' : '',
            '{{PAY_LINK}}' => $on('payments_campaign')
                ? '<p class="mt-3"><a href="'.($sw ? '/sw/malipo-kidijitali?kwa=chakula' : '/digital-payments?kwa=chakula').'">'.($sw ? 'Soma kuhusu malipo ya kidijitali kwa hoteli na migahawa' : 'Read about digital payments for hotels and restaurants').' &rarr;</a></p>' : '',
            '{{TOOLS_BAND}}' => $on('tools')
                ? '<a class="notice-band alt" href="'.($sw ? '/sw/zana' : '/tools').'"><i class="fas fa-calculator"></i><span><strong>'.($sw ? 'Zana za bure kwa biashara yako.' : 'Free tools for your business.').'</strong> '.($sw ? 'Faida, risiti, kodi, ada na SMS. Bila kujisajili.' : 'Profit, receipts, tax, fees and SMS. No sign-up.').'</span><i class="fas fa-arrow-right"></i></a>' : '',
            '{{NAV_TOOLS}}' => $on('tools')
                ? '<a class="dropdown-item" href="'.($sw ? '/sw/zana' : '/tools').'"><i class="fas fa-calculator"></i>'.($sw ? 'Zana za bure' : 'Free tools').'<small>'.($sw ? 'Faida, risiti, kodi na zaidi' : 'Profit, receipts, tax and more').'</small></a>' : '',
            '{{FOOT_EXTRA}}' => ($on('tools') ? '<li><a href="'.($sw ? '/sw/zana' : '/tools').'">'.($sw ? 'Zana za Bure' : 'Free Tools').'</a></li>' : '')
                .($on('videos') && rescue(fn () => \App\Http\Controllers\VideoController::any(), false, false) ? '<li><a href="'.$b.'/videos">'.($sw ? 'Video' : 'Videos').'</a></li>' : ''),
            '{{TITLE}}' => $title,
            '{{DESC}}' => $desc,
            '{{PAGE}}' => "$page.html",
            '{{CANON_URL}}' => $canon,
            '{{EN_URL}}' => $enUrl,
            '{{SW_URL}}' => $swUrl,
            '{{ALT_URL}}' => $alt,
            '{{BASE}}' => $base,
            '{{CSS_V}}' => self::version('css/style.css'),
            '{{JS_V}}' => self::version('js/main.js'),
            // Blog appears in the menu only while the Blog switch is on (and never breaks a page if the database is down).
            '{{NAV_BLOG}}' => rescue(fn () => Setting::enabled('blog'), false, false)
                ? '<a href="'.($lang === 'sw' ? '/sw/blog' : '/blog').'" class="nav-item nav-link">'.($lang === 'sw' ? 'Blogu' : 'Blog').'</a>'
                : '',
        ];

        $source = self::read("partials/$lang/head.html").$body.self::read("partials/$lang/footer.html");
        $svg = rtrim(self::read('partials/mountains.svg'), "\n");

        $lines = explode("\n", $source);
        if (end($lines) === '') {
            array_pop($lines);
        }

        $out = '';
        foreach ($lines as $line) {
            $line = strtr($line, $vars);
            $out .= (str_contains($line, '{{MOUNTAINS}}') ? $svg : $line)."\n";
        }

        if ($absolute) {
            // The partials link to "about.html" etc. relative to the site root.
            $out = preg_replace('#href="(index|about|products|services|agents|careers|contact|privacy|terms)\.html#', 'href="'.$base.($lang === 'sw' ? 'sw/' : '').'$1.html', $out);
        }

        // Counts the visit (switch "visitors"); nothing is added for the owner, staff or the admin preview.
        if (($tag = rescue(fn () => \App\Services\Visitors::tag($page), '', false)) !== '' && ($at = strrpos($out, '</body>')) !== false) {
            $out = substr_replace($out, $tag, $at, 0);
        }

        return $out;
    }

    /** The "Resources" menu (Swahili "Jifunze"): only the parts whose switch is on; empty when none is. */
    private static function resourcesMenu(string $lang, \Closure $on): string
    {
        $sw = $lang === 'sw';
        $b = $sw ? '/sw' : '';
        $items = array_filter([
            $on('blog') ? [$b.'/blog', 'fa-newspaper', $sw ? 'Blogu' : 'Blog', $sw ? 'Makala kwa wafanyabiashara' : 'Articles for business owners'] : null,
            $on('videos') && rescue(fn () => \App\Http\Controllers\VideoController::any(), false, false)
                ? [$b.'/videos', 'fa-circle-play', 'Video'.($sw ? '' : 's'), $sw ? 'Video fupi za jinsi ya kufanya' : 'Short how-to videos'] : null,
            $on('learning') ? [$b.'/learn', 'fa-book-open-reader', $sw ? 'Masomo ya bure' : 'Free lessons', $sw ? 'Kozi fupi kwa SMS na mtandaoni' : 'Short courses by SMS and online'] : null,
            $on('academy') ? [$b.'/academy', 'fa-laptop-code', 'Reho Academy', $sw ? 'Kompyuta na programming, darasa kila wiki' : 'Computer and programming classes, live every week'] : null,
            $on('store') ? [$b.'/store', 'fa-book', $sw ? 'Duka la mafunzo' : 'Learning store', $sw ? 'Vitabu, workbook na vipindi' : 'E-books, workbooks and sessions'] : null,
            $on('subscribers') ? [$b.'/join', 'fa-user-plus', $sw ? 'Familia ya RehoSpace' : 'The RehoSpace Family', $sw ? 'Habari na ofa kwa SMS, bure' : 'News and offers by SMS, free'] : null,
        ]);
        if (! $items) {
            return '';
        }
        $links = implode('', array_map(fn ($i) => '<a class="dropdown-item" href="'.$i[0].'"><i class="fas '.$i[1].'"></i>'.$i[2].'<small>'.$i[3].'</small></a>', $items));

        return '<div class="nav-item dropdown"><a href="'.$items[array_key_first($items)][0].'" class="nav-link dropdown-toggle" role="button" data-bs-toggle="dropdown" aria-expanded="false">'
            .($sw ? 'Jifunze' : 'Resources').'</a><div class="dropdown-menu mega-menu mega-resources">'.$links.'</div></div>';
    }

    /** Swap the site-wide OG/Twitter image and type for a page's own. */
    private static function applyMeta(string $html, array $meta): string
    {
        $default = 'https://rehospace.com/img/og-image.jpg';
        if (! empty($meta['image'])) {
            $html = str_replace($default, e($meta['image']), $html);
            $html = str_replace('content="1200">', 'content="'.(int) ($meta['image_width'] ?? 1200).'">', $html);
            $html = str_replace('content="630">', 'content="'.(int) ($meta['image_height'] ?? 630).'">', $html);
        }
        if (! empty($meta['image_alt'])) {
            $html = preg_replace('#<meta property="og:image:alt" content="[^"]*">#', '<meta property="og:image:alt" content="'.e($meta['image_alt']).'">', $html, 1);
        }
        if (! empty($meta['type'])) {
            $html = str_replace('<meta property="og:type" content="website">', '<meta property="og:type" content="'.e($meta['type']).'">', $html);
        }

        return $html;
    }

    /** A page switched off in the website editor answers 404. The home and 404 pages can't be hidden. */
    public static function hidden(string $lang, string $page): bool
    {
        return ! in_array($page, ['index', '404'], true) && rescue(fn () => (bool) Setting::get("site.hidden.$lang.$page"), false, false);
    }

    /** The original file of a page ("about") or partial ("_head", "_footer"). */
    public static function file(string $lang, string $page): string
    {
        return file_get_contents(resource_path('site/'.self::path($lang, $page)));
    }

    public static function path(string $lang, string $page): string
    {
        return str_starts_with($page, '_') ? 'partials/'.$lang.'/'.substr($page, 1).'.html' : "pages/$lang/$page.html";
    }

    /** What visitors see now: the published version, or the original file. */
    public static function current(string $lang, string $page): string
    {
        return self::live($lang, $page)['html'] ?? self::file($lang, $page);
    }

    public static function forget(string $lang, string $page): void
    {
        Cache::forget("site.live.$lang.$page");
    }

    /** The published version from the website editor, cached until the next publish. Empty when none (or the database is down). */
    private static function live(string $lang, string $page): array
    {
        return rescue(fn () => Cache::rememberForever("site.live.$lang.$page", function () use ($lang, $page) {
            $v = SitePageVersion::live($lang, $page);

            return $v ? ['html' => $v->html, 'title' => $v->title, 'description' => $v->description] : [];
        }), [], false);
    }

    private static function read(string $file): string
    {
        if (isset(self::$overrides[$file])) {
            return self::$overrides[$file];
        }
        if (preg_match('#^(pages|partials)/(en|sw)/([a-z0-9-]+)\.html$#', $file, $m)) {
            $live = self::live($m[2], ($m[1] === 'partials' ? '_' : '').$m[3]);
            if (isset($live['html'])) {
                return $live['html'];
            }
        }

        return file_get_contents(resource_path("site/$file"));
    }

    /** First 8 hex digits of the file's md5, the cache-busting ?v= of build.sh. */
    private static function version(string $publicFile): string
    {
        $path = public_path($publicFile);

        return Cache::remember('site.v.'.$publicFile.'.'.@filemtime($path), 86400, fn () => substr(md5_file($path), 0, 8));
    }
}
