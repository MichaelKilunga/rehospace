<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Setting;
use App\Support\Cta;
use App\Support\SitePage;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Blog articles and the share page every social post gets. */
class PostController extends Controller
{
    public function index(string $lang = 'en'): Response
    {
        abort_unless(Setting::enabled('blog'), 404);

        // Two kinds: full articles, and the social posts that already went out (they open at /p/{code}).
        $hasArticles = Post::live()->where('type', 'article')->exists();
        $tab = in_array(request('type'), ['articles', 'posts'], true) ? request('type') : ($hasArticles ? 'articles' : 'posts');
        $posts = Post::live()->where('type', $tab === 'posts' ? 'social' : 'article')
            ->orderByDesc('publish_at')->orderByDesc('id')->paginate(12)->withQueryString();

        $sw = $lang === 'sw';
        $title = $sw ? 'Blogu: Mafunzo ya Biashara na Mifumo | RehoSpace' : 'Blog: Business and Software Tips | RehoSpace';
        $desc = $sw ? 'Makala za Kiswahili kuhusu kusimamia duka la dawa, duka, daycare na SMS kwa wingi, kutoka RehoSpace.'
            : 'Practical articles on running a pharmacy, a shop, a daycare and bulk SMS in Tanzania, from RehoSpace.';

        if ($tab === 'posts') {
            $title = $sw ? 'Machapisho ya RehoSpace: Picha na Video za Biashara | RehoSpace' : 'RehoSpace Posts: Pictures and Videos for Business | RehoSpace';
            $desc = $sw ? 'Machapisho yote ya RehoSpace kwenye mitandao ya kijamii: vidokezo vya biashara, mifumo ya duka la dawa, maduka, daycare na SMS.'
                : 'Every RehoSpace social post in one place: business tips and our pharmacy, shop, daycare and SMS systems.';
        }
        // Each tab and page has its own address, so search engines index them separately.
        $query = array_filter(['type' => request()->has('type') ? $tab : null, 'page' => $posts->currentPage() > 1 ? $posts->currentPage() : null]);
        $path = 'blog'.($query ? '?'.http_build_query($query) : '');

        $site = rtrim(config('site.url'), '/');
        $ld = [
            '@context' => 'https://schema.org', '@type' => 'Blog', '@id' => $site.'/blog#blog', 'name' => 'RehoSpace Blog',
            'url' => $site.($sw ? '/sw/blog' : '/blog'), 'inLanguage' => $sw ? 'sw' : 'en', 'publisher' => ['@id' => $site.'/#organization'],
            'blogPost' => $posts->map(fn ($p) => array_filter([
                '@type' => 'BlogPosting', 'headline' => Str::limit($p->title, 110, ''),
                'url' => $p->type === 'social' ? $p->shareUrl() : $site.($p->lang === 'sw' ? '/sw' : '').'/blog/'.$p->slug,
                'datePublished' => $p->publish_at?->toAtomString(), 'image' => $p->coverUrl(),
            ]))->values()->all(),
        ];

        $body = view('hub.blog-index', compact('posts', 'sw', 'tab', 'ld'))->render();

        return $this->page($lang, $path, $title, $desc, $body);
    }

    public function show(string $lang, string $slug): Response
    {
        abort_unless(Setting::enabled('blog'), 404);
        $post = Post::where('slug', $slug)->where('type', 'article')->firstOrFail();
        abort_unless($post->isLive(), 404);

        return $this->render($post, $lang);
    }

    /** /p/{code}: the short link for any post, shared on social media and WhatsApp. */
    public function share(string $code): Response
    {
        abort_unless(Setting::enabled('blog'), 404);
        $post = Post::where('code', strtoupper($code))->firstOrFail();
        abort_unless($post->isLive(), 404);

        return $this->render($post, $post->lang, 'p/'.$post->code);
    }

    private function render(Post $post, string $lang, ?string $path = null): Response
    {
        $sw = $post->lang !== 'en';
        $html = $post->body ? Str::markdown($post->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) : null;
        $cta = ['label' => Cta::label($post), 'url' => $post->goUrl('web')];
        $share = $this->shareLinks($post);

        $desc = $post->summary ?: Str::limit(strip_tags((string) ($html ?? $post->caption)), 155);

        // Where the same post lives on our social pages: real links out, and proof the profiles are ours.
        $elsewhere = $post->targets()->where('status', 'posted')->whereNotNull('permalink')->get(['platform', 'permalink'])
            ->filter(fn ($t) => str_starts_with((string) $t->permalink, 'https://'))->values();
        // Internal links: more from the same product, newest first.
        $related = Post::live()->where('id', '!=', $post->id)->when($post->product, fn ($q) => $q->where('product', $post->product))
            ->orderByDesc('publish_at')->limit(3)->get();
        $ld = $this->structuredData($post, $desc, $elsewhere->pluck('permalink')->all(), $sw);

        $body = view('hub.post', compact('post', 'html', 'cta', 'share', 'sw', 'elsewhere', 'related', 'ld'))->render();

        $size = $post->type === 'article' && $post->cover ? @getimagesize(public_path('media/'.$post->cover)) : null;

        return $this->page($lang, $path ?? 'blog/'.$post->slug, $post->title.' | RehoSpace', $desc, $body, [
            'image' => $post->coverUrl(),
            'image_width' => $size[0] ?? 1080,
            'image_height' => $size[1] ?? 1350,
            'image_alt' => $post->title,
            'type' => 'article',
        ]);
    }

    /** BlogPosting + breadcrumbs, so search engines understand the page and who published it. */
    private function structuredData(Post $post, string $desc, array $sameAs, bool $sw): array
    {
        $site = rtrim(config('site.url'), '/');
        $url = $post->type === 'article' ? $site.($post->lang === 'sw' ? '/sw' : '').'/blog/'.$post->slug : $post->shareUrl();
        $blog = $site.($sw ? '/sw/blog' : '/blog');

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                array_filter([
                    '@type' => 'BlogPosting',
                    '@id' => $url.'#post',
                    'mainEntityOfPage' => $url,
                    'headline' => Str::limit($post->title, 110, ''),
                    'description' => $desc,
                    'image' => $post->coverUrl(),
                    'datePublished' => $post->publish_at?->toAtomString(),
                    'dateModified' => ($post->updated_at ?? $post->publish_at)?->toAtomString(),
                    'inLanguage' => $post->lang,
                    'articleSection' => $post->type === 'article' ? ($sw ? 'Makala' : 'Articles') : ($sw ? 'Machapisho' : 'Posts'),
                    'about' => $post->productName(),
                    'author' => ['@id' => $site.'/#organization'],
                    'publisher' => ['@id' => $site.'/#organization'],
                    'sameAs' => $sameAs ?: null,
                ]),
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => $sw ? 'Mwanzo' : 'Home', 'item' => $site.($sw ? '/sw/' : '/')],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => $sw ? 'Blogu' : 'Blog', 'item' => $blog.($post->type === 'social' ? '?type=posts' : '')],
                        ['@type' => 'ListItem', 'position' => 3, 'name' => $post->title, 'item' => $url],
                    ],
                ],
            ],
        ];
    }

    private function shareLinks(Post $post): array
    {
        $u = fn (string $p) => rawurlencode($post->shareUrl().'?p='.$p);
        $t = rawurlencode($post->title);

        return [
            'whatsapp' => 'https://wa.me/?text='.rawurlencode($post->title.' '.$post->shareUrl().'?p=whatsapp'),
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u='.$u('facebook'),
            'x' => 'https://twitter.com/intent/tweet?text='.$t.'&url='.$u('x'),
            'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url='.$u('linkedin'),
            'telegram' => 'https://t.me/share/url?url='.$u('telegram').'&text='.$t,
            'copy' => $post->shareUrl(),
        ];
    }

    private function page(string $lang, string $path, string $title, string $desc, string $body, array $meta = []): Response
    {
        return response(SitePage::wrap($lang, $path, $title, $desc, $body, $meta))
            ->header('Content-Type', 'text/html; charset=utf-8');
    }
}
