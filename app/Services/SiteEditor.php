<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SitePageVersion;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Website editor: the checks run before a page goes live, publishing, restoring, and a line diff.
 * Errors stop a publish. Warnings can be accepted by ticking "publish anyway".
 */
class SiteEditor
{
    /** Tags whose opening and closing must match (others, like <p> and <li>, may close themselves in HTML). */
    private const PAIRED = ['html', 'head', 'body', 'div', 'section', 'main', 'nav', 'header', 'footer', 'article', 'aside',
        'ul', 'ol', 'table', 'form', 'a', 'button', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'select', 'textarea', 'label', 'strong', 'em', 'i', 'b', 'small'];

    public function __construct(private Sms $sms) {}

    /** page key => label. "_head" and "_footer" are the header (with the menu) and the footer shared by every page. */
    public static function items(string $lang = 'en'): array
    {
        $labels = ['index' => 'Home', '404' => 'Page not found (404)', 'pillpointone-agents' => 'PillPointOne agents'];
        $items = ['_head' => 'Header & menu (every page)', '_footer' => 'Footer (every page)'];
        foreach (array_keys(config("site.pages.$lang", [])) as $p) {
            $items[$p] = $labels[$p] ?? ucfirst(str_replace('-', ' ', $p));
        }

        return $items;
    }

    public static function valid(string $lang, string $page): bool
    {
        return in_array($lang, ['en', 'sw'], true) && array_key_exists($page, self::items($lang));
    }

    /** @return array{0: string[], 1: string[]} [errors, warnings] */
    public function check(string $lang, string $page, string $html, bool $owner, ?int $baseId = null): array
    {
        $errors = $warnings = [];
        if (trim(strip_tags($html, '<img><svg><iframe>')) === '') {
            return [['The page is empty.'], []];
        }
        $live = SitePage::current($lang, $page);

        // Tags must open and close in the right order.
        if (str_starts_with($page, '_')) {
            $head = $page === '_head' ? $html : SitePage::current($lang, '_head');
            $foot = $page === '_footer' ? $html : SitePage::current($lang, '_footer');
            if ($e = $this->balance($head.$foot, $page === '_head' ? 0 : strlen($head), $page === '_head' ? strlen($head) : strlen($head.$foot), $page === '_head' ? 'footer' : 'header')) {
                $errors[] = $e;
            }
        } elseif ($e = $this->balance($html, 0, strlen($html), '')) {
            $errors[] = $e;
        }

        // Scripts and event handlers: staff may keep the ones already there but not add new ones.
        $new = array_diff($this->active($html), $this->active($live));
        if ($new) {
            $sample = mb_substr(reset($new), 0, 80);
            if (! $owner) {
                $errors[] = 'Scripts and on…="" handlers can only be added by the owner: '.$sample;
            } else {
                foreach ($new as $n) {
                    if (preg_match('#<script[^>]+src=["\']?https?://#i', $n)) {
                        $warnings[] = 'A script from another website is added: '.mb_substr($n, 0, 100).'. Only keep it if you trust that site.';
                    }
                }
            }
        }

        // Placeholders like {{TITLE}} fill in the menu, links and SEO tags.
        preg_match_all('/\{\{[A-Z_]+\}\}/', $live, $a);
        preg_match_all('/\{\{[A-Z_]+\}\}/', $html, $b);
        if ($gone = array_values(array_diff(array_unique($a[0]), $b[0]))) {
            $warnings[] = 'These placeholders were removed: '.implode(', ', $gone).'. Parts of the page or the SEO tags may go missing.';
        }

        foreach (array_slice($this->brokenLinks($lang, $html), 0, 8) as $href) {
            $warnings[] = 'This link goes to a page that does not exist: '.$href;
        }

        // $baseId: the live version id when the draft was started (0 = the original file).
        if ($baseId !== null && (SitePageVersion::live($lang, $page)?->id ?? 0) !== $baseId) {
            $warnings[] = 'Someone published this page after this draft was started. Publishing replaces their changes.';
        }

        return [$errors, $warnings];
    }

    public function publish(SitePageVersion $draft, ?int $by, bool $byStaff): SitePageVersion
    {
        DB::transaction(function () use ($draft, $by) {
            SitePageVersion::where('lang', $draft->lang)->where('page', $draft->page)->where('status', 'published')->update(['status' => 'archived']);
            $draft->update(['status' => 'published', 'published_at' => now(), 'user_id' => $by ?? $draft->user_id]);
        });
        SitePage::forget($draft->lang, $draft->page);
        AuditLog::record('website.published', $draft->lang.'/'.$draft->page, ['version' => $draft->id, 'note' => $draft->note]);
        if ($byStaff) {
            $this->sms->owner('RehoSpace: '.($draft->user?->name ?? 'Staff').' published '.$draft->lang.'/'.$draft->page.' on the website. Check or undo: rehospace.com/admin/website/'.$draft->lang.'/'.$draft->page, 'site-pub-'.$draft->id);
        }

        return $draft;
    }

    /** A new published copy of an old version (or of the original file when $from is null): nothing is ever lost. */
    public function restore(string $lang, string $page, ?SitePageVersion $from, ?int $by, bool $byStaff): SitePageVersion
    {
        $copy = SitePageVersion::create([
            'lang' => $lang, 'page' => $page, 'html' => $from ? $from->html : SitePage::file($lang, $page),
            'title' => $from?->title, 'description' => $from?->description, 'status' => 'draft', 'user_id' => $by,
            'note' => $from ? 'Restored version #'.$from->id : 'Restored the original page',
        ]);

        return $this->publish($copy, $by, $byStaff);
    }

    /**
     * Line diff (longest common subsequence). Returns rows of [op, text] where op is ' ', '-' or '+',
     * with unchanged stretches folded to 3 lines of context. Null when the pages are too big to compare.
     */
    public static function diff(string $old, string $new): ?array
    {
        $a = explode("\n", str_replace("\r\n", "\n", $old));
        $b = explode("\n", str_replace("\r\n", "\n", $new));
        // Common start and end are cheap to skip.
        $pre = 0;
        while ($pre < count($a) && $pre < count($b) && $a[$pre] === $b[$pre]) {
            $pre++;
        }
        $suf = 0;
        while ($suf < count($a) - $pre && $suf < count($b) - $pre && $a[count($a) - 1 - $suf] === $b[count($b) - 1 - $suf]) {
            $suf++;
        }
        $x = array_slice($a, $pre, count($a) - $pre - $suf);
        $y = array_slice($b, $pre, count($b) - $pre - $suf);
        $n = count($x);
        $m = count($y);
        if ($n * $m > 4_000_000) {
            return null;
        }
        $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $L[$i][$j] = $x[$i] === $y[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
            }
        }
        $rows = array_map(fn ($l) => [' ', $l], array_slice($a, 0, $pre));
        for ($i = $j = 0; $i < $n || $j < $m;) {
            if ($i < $n && $j < $m && $x[$i] === $y[$j]) {
                $rows[] = [' ', $x[$i++]];
                $j++;
            } elseif ($j < $m && ($i >= $n || $L[$i][$j + 1] >= $L[$i + 1][$j])) {
                $rows[] = ['+', $y[$j++]];
            } else {
                $rows[] = ['-', $x[$i++]];
            }
        }
        foreach (array_slice($a, count($a) - $suf) as $l) {
            $rows[] = [' ', $l];
        }

        // Fold long unchanged stretches.
        $out = [];
        $count = count($rows);
        foreach ($rows as $k => $r) {
            if ($r[0] !== ' ') {
                $out[] = $r;

                continue;
            }
            $near = false;
            for ($d = -3; $d <= 3 && ! $near; $d++) {
                $near = isset($rows[$k + $d]) && $rows[$k + $d][0] !== ' ';
            }
            if ($near) {
                $out[] = $r;
            } elseif (! $out || end($out)[0] !== '…') {
                $out[] = ['…', ''];
            }
        }

        return $count && $out !== [['…', '']] ? $out : [];
    }

    /**
     * First tag that opens or closes out of order, as a sentence, or null when everything matches.
     * Only [$from, $to) of $html is the part being edited; the rest is the shared header or footer ($other).
     */
    private function balance(string $html, int $from, int $to, string $other): ?string
    {
        $clean = preg_replace_callback('#<!--.*?-->|<(script|style)\b[^>]*>.*?</\1>#is', fn ($m) => str_repeat(' ', strlen($m[0])), $html);
        preg_match_all('#<(/?)([a-zA-Z][a-zA-Z0-9]*)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*?(/?)>#', $clean, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $at = fn (int $pos) => $pos >= $from && $pos < $to
            ? 'line '.(substr_count(substr($html, $from, $pos - $from), "\n") + 1)
            : 'in the '.$other;
        $stack = [];
        foreach ($tags as $t) {
            $tag = strtolower($t[2][0]);
            if (! in_array($tag, self::PAIRED, true) || $t[3][0] === '/') {
                continue;
            }
            $pos = $t[0][1];
            if ($t[1][0] === '') {
                $stack[] = [$tag, $pos];

                continue;
            }
            $open = array_pop($stack);
            if (! $open) {
                return ucfirst($at($pos)).": </$tag> closes a tag that was never opened.";
            }
            if ($open[0] !== $tag) {
                return ucfirst($at($pos)).": </$tag> closes <{$open[0]}> (opened {$at($open[1])}). A tag is missing or in the wrong place.";
            }
        }
        if ($stack) {
            $open = end($stack);

            return ucfirst($at($open[1])).": <{$open[0]}> is never closed.";
        }

        return null;
    }

    /** @return string[] scripts, on…="" handlers and javascript: links in the HTML */
    private function active(string $html): array
    {
        preg_match_all('#<script\b[^>]*>.*?</script>|\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)|javascript:[^"\'\s>]*#is', $html, $m);

        return array_values(array_unique(array_map(fn ($s) => trim(preg_replace('/\s+/', ' ', $s)), $m[0])));
    }

    /** Links to our own site that no route answers. */
    private function brokenLinks(string $lang, string $html): array
    {
        preg_match_all('#href="([^"]*)"#i', $html, $m);
        $bad = [];
        foreach (array_unique($m[1]) as $href) {
            if ($href === '' || preg_match('#^(\#|https?:|mailto:|tel:|sms:|whatsapp:|data:|//)#i', $href) || str_contains($href, '{{') && ! str_starts_with($href, '{{BASE}}')) {
                continue;
            }
            $path = str_starts_with($href, '{{BASE}}') ? '/'.substr($href, 8) : $href;   // {{BASE}} always leads to the site root
            if (! str_starts_with($path, '/')) {
                $path = str_starts_with($path, '../') ? '/'.substr($path, 3) : '/'.($lang === 'sw' ? 'sw/' : '').$path;
            }
            $path = strtok($path, '?#') ?: '/';
            if (is_file(public_path(ltrim($path, '/')))) {
                continue;
            }
            try {
                $route = Route::getRoutes()->match(Request::create($path, 'GET'));
                if ($route->isFallback) {
                    $bad[] = $href;
                }
            } catch (Throwable) {
                $bad[] = $href;
            }
        }

        return $bad;
    }
}
