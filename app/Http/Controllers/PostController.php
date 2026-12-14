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

        $body = view('hub.blog-index', compact('posts', 'sw', 'tab'))->render();

        return $this->page($lang, 'blog', $title, $desc, $body);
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

        $body = view('hub.post', compact('post', 'html', 'cta', 'share', 'sw'))->render();
        $desc = $post->summary ?: Str::limit(strip_tags((string) ($html ?? $post->caption)), 155);

        return $this->page($lang, $path ?? 'blog/'.$post->slug, $post->title.' | RehoSpace', $desc, $body, [
            'image' => $post->coverUrl(),
            'image_width' => 1080,
            'image_height' => 1350,
            'image_alt' => $post->title,
            'type' => 'article',
        ]);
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
