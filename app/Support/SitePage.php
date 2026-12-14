<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Renders the hand-written public pages exactly as _src/build.sh did: the head
 * partial, the page body and the footer partial of one language, with literal
 * {{PLACEHOLDER}} replacement. New Blade pages (blog, downloads) reuse the same
 * head and footer through wrap(), so the whole site keeps one look.
 */
class SitePage
{
    public static function exists(string $lang, string $page): bool
    {
        return isset(config('site.pages')[$lang][$page]);
    }

    /** One of the original pages, byte-for-byte as build.sh produced it. */
    public static function render(string $lang, string $page): string
    {
        [$title, $desc] = config("site.pages.$lang.$page");
        $body = self::read("pages/$lang/$page.html");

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
        $store = rescue(fn () => Setting::enabled('store'), false, false);

        $vars = [
            // Familia ya RehoSpace (switch "subscribers"): the menu entry for members, a band above the footer, and the learner sign-up on Careers.
            '{{NAV_FAMILIA}}' => ($familia || $store)
                ? '<a href="'.$b.'/familia" class="nav-item nav-link"><i class="fas fa-user-circle me-1"></i>'.($sw ? 'Jiunge Reho' : 'Join Reho').'</a>'
                : '',
            '{{JOIN_BAND}}' => $familia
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

        return $out;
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

    private static function read(string $file): string
    {
        return file_get_contents(resource_path("site/$file"));
    }

    /** First 8 hex digits of the file's md5, the cache-busting ?v= of build.sh. */
    private static function version(string $publicFile): string
    {
        $path = public_path($publicFile);

        return Cache::remember('site.v.'.$publicFile.'.'.@filemtime($path), 86400, fn () => substr(md5_file($path), 0, 8));
    }
}
