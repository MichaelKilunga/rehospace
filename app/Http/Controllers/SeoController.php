<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Setting;
use App\Support\IndexNow;
use Illuminate\Http\Response;

/** What search engines read: the sitemap, the blog's RSS feed and the IndexNow key. */
class SeoController extends Controller
{
    private const PAGES = ['index', 'about', 'products', 'services', 'careers', 'agents', 'pillpointone-agents', 'contact', 'privacy', 'terms'];

    public function sitemap(): Response
    {
        $site = rtrim(config('site.url'), '/');
        $urls = [];

        // The original pages, each with its English and Swahili twin.
        foreach (self::PAGES as $p) {
            if (\App\Support\SitePage::hidden('en', $p) && \App\Support\SitePage::hidden('sw', $p)) {
                continue;
            }
            $clean = $p === 'index' ? '' : $p;
            $urls[] = ['loc' => "$site/$clean", 'alt' => ['en' => "$site/$clean", 'sw' => "$site/sw/$clean"], 'freq' => 'monthly', 'prio' => $p === 'index' ? '1.0' : '0.8'];
            $urls[] = ['loc' => "$site/sw/$clean", 'alt' => ['en' => "$site/$clean", 'sw' => "$site/sw/$clean"], 'freq' => 'monthly', 'prio' => $p === 'index' ? '1.0' : '0.8'];
        }

        if (Setting::enabled('downloads')) {
            foreach (['download', 'download/rehopos', 'download/pillpointone'] as $p) {
                $urls[] = ['loc' => "$site/$p", 'alt' => ['en' => "$site/$p", 'sw' => "$site/sw/$p"], 'freq' => 'weekly', 'prio' => '0.9'];
                $urls[] = ['loc' => "$site/sw/$p", 'alt' => ['en' => "$site/$p", 'sw' => "$site/sw/$p"], 'freq' => 'weekly', 'prio' => '0.9'];
            }
        }

        if (Setting::enabled('videos')) {
            foreach (['videos', 'sw/videos'] as $p) {
                $urls[] = ['loc' => "$site/$p", 'alt' => ['en' => "$site/videos", 'sw' => "$site/sw/videos"], 'freq' => 'weekly', 'prio' => '0.7'];
            }
        }

        // Pages whose English and Swahili addresses differ.
        $pairs = [];
        foreach (config('site.paths') as $key => $p) {
            if (! \App\Support\SitePage::hidden('en', $key) && ! \App\Support\SitePage::hidden('sw', $key)) {
                $pairs[] = [$p['en'], 'sw/'.$p['sw'], '0.9'];
            }
        }
        if (Setting::enabled('payments_campaign')) {
            $pairs[] = ['digital-payments', 'sw/malipo-kidijitali', '0.9'];
        }
        if (Setting::enabled('tools')) {
            $pairs[] = ['tools', 'sw/zana', '0.9'];
            foreach (config('tools.tools') as $t) {
                $pairs[] = ['tools/'.$t[0], 'sw/zana/'.$t[1], '0.8'];
            }
        }
        foreach ($pairs as [$en, $swPath, $prio]) {
            $alt = ['en' => "$site/$en", 'sw' => "$site/$swPath"];
            $urls[] = ['loc' => "$site/$en", 'alt' => $alt, 'freq' => 'weekly', 'prio' => $prio];
            $urls[] = ['loc' => "$site/$swPath", 'alt' => $alt, 'freq' => 'weekly', 'prio' => $prio];
        }

        if (Setting::enabled('subscribers')) {
            foreach (['familia', 'join'] as $p) {
                $urls[] = ['loc' => "$site/$p", 'alt' => ['en' => "$site/$p", 'sw' => "$site/sw/$p"], 'freq' => 'monthly', 'prio' => '0.7'];
                $urls[] = ['loc' => "$site/sw/$p", 'alt' => ['en' => "$site/$p", 'sw' => "$site/sw/$p"], 'freq' => 'monthly', 'prio' => '0.7'];
            }
        }

        foreach (['kits', 'partners', 'talent'] as $x) {
            if (Setting::enabled($x)) {
                foreach ([$x, "sw/$x"] as $p) {
                    $urls[] = ['loc' => "$site/$p", 'alt' => ['en' => "$site/$x", 'sw' => "$site/sw/$x"], 'freq' => 'weekly', 'prio' => '0.8'];
                }
            }
        }

        // Free lessons: each course is in one language, so there is no twin to point at.
        if (Setting::enabled('learning')) {
            foreach (['learn', 'sw/learn'] as $p) {
                $urls[] = ['loc' => "$site/$p", 'alt' => ['en' => "$site/learn", 'sw' => "$site/sw/learn"], 'freq' => 'weekly', 'prio' => '0.8'];
            }
            foreach (\App\Models\LearnCourse::where('status', 'published')->get() as $c) {
                $urls[] = ['loc' => $site.$c->url(), 'alt' => [$c->lang => $site.$c->url()], 'freq' => 'weekly', 'prio' => '0.7'];
                foreach ($c->liveLessons() as $l) {
                    $u = $site.$c->url().'/'.$l->slug;
                    $urls[] = ['loc' => $u, 'alt' => [$c->lang => $u], 'freq' => 'monthly', 'prio' => '0.6'];
                }
            }
        }

        if (Setting::enabled('programmes')) {
            $urls[] = ['loc' => "$site/programmes", 'alt' => ['en' => "$site/programmes", 'sw' => "$site/sw/programmes"], 'freq' => 'weekly', 'prio' => '0.8'];
            $urls[] = ['loc' => "$site/sw/programmes", 'alt' => ['en' => "$site/programmes", 'sw' => "$site/sw/programmes"], 'freq' => 'weekly', 'prio' => '0.8'];
        }

        if (Setting::enabled('academy')) {
            $urls[] = ['loc' => "$site/academy", 'alt' => ['en' => "$site/academy", 'sw' => "$site/sw/academy"], 'freq' => 'weekly', 'prio' => '0.9'];
            $urls[] = ['loc' => "$site/sw/academy", 'alt' => ['en' => "$site/academy", 'sw' => "$site/sw/academy"], 'freq' => 'weekly', 'prio' => '0.9'];
        }

        if (Setting::enabled('store')) {
            $paths = ['store'];
            foreach (\App\Models\StoreProduct::onSale()->pluck('slug') as $slug) {
                $paths[] = 'store/'.$slug;
            }
            foreach ($paths as $p) {
                $urls[] = ['loc' => "$site/$p", 'alt' => ['en' => "$site/$p", 'sw' => "$site/sw/$p"], 'freq' => 'weekly', 'prio' => '0.8'];
                $urls[] = ['loc' => "$site/sw/$p", 'alt' => ['en' => "$site/$p", 'sw' => "$site/sw/$p"], 'freq' => 'weekly', 'prio' => '0.8'];
            }
        }

        if (Setting::enabled('blog')) {
            $latest = Post::live()->max('publish_at');
            foreach (['blog', 'sw/blog'] as $p) {
                $urls[] = ['loc' => "$site/$p", 'mod' => $latest, 'freq' => 'daily', 'prio' => '0.9'];
            }
            foreach (Post::live()->orderByDesc('publish_at')->get(['type', 'code', 'slug', 'lang', 'publish_at', 'updated_at']) as $post) {
                $urls[] = ['loc' => $this->postUrl($post), 'mod' => max($post->publish_at, $post->updated_at), 'freq' => 'monthly', 'prio' => $post->type === 'article' ? '0.8' : '0.6'];
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>'.e($u['loc']).'</loc>';
            foreach ($u['alt'] ?? [] as $lang => $href) {
                $xml .= '<xhtml:link rel="alternate" hreflang="'.$lang.'" href="'.e($href).'"/>';
            }
            if (! empty($u['mod'])) {
                $xml .= '<lastmod>'.\Illuminate\Support\Carbon::parse($u['mod'])->toAtomString().'</lastmod>';
            }
            $xml .= '<changefreq>'.$u['freq'].'</changefreq><priority>'.$u['prio'].'</priority></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml)->header('Content-Type', 'application/xml; charset=utf-8')->header('Cache-Control', 'public, max-age=3600');
    }

    /** RSS 2.0: the newest articles and posts, so readers and search engines see new content at once. */
    public function feed(): Response
    {
        abort_unless(Setting::enabled('blog'), 404);
        $site = rtrim(config('site.url'), '/');
        $items = Post::live()->orderByDesc('publish_at')->orderByDesc('id')->limit(30)->get();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/"><channel>'."\n"
            .'<title>RehoSpace Blog</title><link>'.$site.'/blog</link>'
            .'<atom:link href="'.$site.'/feed.xml" rel="self" type="application/rss+xml"/>'
            .'<description>Makala na machapisho ya RehoSpace: mifumo ya duka la dawa, maduka, daycare, SMS kwa wingi na mafunzo ya software.</description>'
            .'<language>sw</language>'
            .($items->first() ? '<lastBuildDate>'.$items->first()->publish_at?->toRfc2822String().'</lastBuildDate>' : '')."\n";
        foreach ($items as $p) {
            $url = $this->postUrl($p);
            $text = $p->summary ?: \Illuminate\Support\Str::limit(strip_tags((string) ($p->caption ?? $p->body)), 300);
            $xml .= '<item><title>'.e($p->title).'</title><link>'.e($url).'</link><guid isPermaLink="true">'.e($url).'</guid>'
                .'<pubDate>'.$p->publish_at?->toRfc2822String().'</pubDate>'
                .'<category>'.($p->type === 'article' ? 'Makala' : 'Machapisho').'</category>'
                .($p->productName() ? '<category>'.e($p->productName()).'</category>' : '')
                .'<description>'.e($text).'</description>'
                .($p->coverUrl() ? '<media:content url="'.e($p->coverUrl()).'" medium="image"/>' : '')
                .'</item>'."\n";
        }
        $xml .= '</channel></rss>'."\n";

        return response($xml)->header('Content-Type', 'application/rss+xml; charset=utf-8')->header('Cache-Control', 'public, max-age=900');
    }

    /** IndexNow proves we own the site by serving our key at /{key}.txt. */
    public function indexNowKey(string $key): Response
    {
        abort_unless(hash_equals(IndexNow::key(), $key), 404);

        return response($key)->header('Content-Type', 'text/plain; charset=utf-8');
    }

    private function postUrl(Post $post): string
    {
        $site = rtrim(config('site.url'), '/');

        return $post->type === 'article' ? $site.($post->lang === 'sw' ? '/sw' : '').'/blog/'.$post->slug : $site.'/p/'.$post->code;
    }
}
