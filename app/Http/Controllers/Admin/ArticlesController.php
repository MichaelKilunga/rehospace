<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Post;
use App\Support\Cta;
use App\Support\IndexNow;
use App\Support\YouTube;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Blog articles: write, save as a draft, publish now or on a date. They show on /blog and /sw/blog. */
class ArticlesController extends Controller
{
    public const TZ = 'Africa/Dar_es_Salaam';

    public function index()
    {
        return view('admin.articles', [
            'articles' => Post::where('type', 'article')->orderByRaw("case when status = 'draft' then 0 else 1 end")->orderByDesc('publish_at')->orderByDesc('id')->get(),
            'clicks' => \App\Models\Click::selectRaw('code, count(*) as n')->whereIn('code', Post::where('type', 'article')->pluck('code'))->groupBy('code')->pluck('n', 'code'),
        ]);
    }

    public function edit(?Post $post = null)
    {
        $post = $post?->exists ? $post : new Post(['lang' => 'sw', 'product' => 'rehospace', 'cta' => 'whatsapp', 'status' => 'draft', 'type' => 'article']);
        abort_unless($post->type === 'article', 404);

        return view('admin.article', ['a' => $post, 'ctas' => collect(Cta::LABELS)->map(fn ($l) => $l[1])]);
    }

    public function save(Request $request, ?Post $post = null)
    {
        $post = $post?->exists ? $post : new Post(['type' => 'article']);
        abort_unless($post->type === 'article', 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:60000'],
            'lang' => ['required', 'in:sw,en'],
            'product' => ['required', Rule::in(array_keys(Post::PRODUCTS))],
            'cta' => ['required', Rule::in(array_keys(Cta::LABELS))],
            'cta_url' => ['nullable', 'required_if:cta,url', 'url:https', 'max:255'],
            'youtube_url' => ['nullable', 'string', 'max:255', YouTube::rule()],
            'slug' => ['nullable', 'regex:/^[a-z0-9-]+$/', 'max:120', Rule::unique('posts', 'slug')->ignore($post->id)],
            'publish' => ['required', 'in:draft,now,later'],
            'publish_at' => ['nullable', 'required_if:publish,later', 'date'],
            'picture' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            'faq' => ['nullable', 'string', 'max:6000'],
        ]);
        $wasLive = $post->exists && $post->isLive();

        $post->fill(collect($data)->only(['title', 'summary', 'body', 'lang', 'product', 'cta'])->all() + [
            'cta_url' => $data['cta'] === 'url' ? $data['cta_url'] : null,
            'youtube_url' => $data['youtube_url'] ?? null,
            'faq' => self::readFaq($data['faq'] ?? ''),
        ]);
        $post->slug = ($data['slug'] ?? null) ?: ($post->slug ?: $this->freeSlug($data['title']));
        $post->code = $post->code ?: self::nextCode();
        $post->status = match ($data['publish']) {
            'draft' => 'draft', 'now' => 'published', 'later' => 'scheduled',
        };
        $post->publish_at = match ($data['publish']) {
            'draft' => $post->publish_at,
            'now' => $wasLive ? $post->publish_at : now(),
            'later' => Carbon::parse($data['publish_at'], self::TZ)->utc(),
        };
        if ($request->hasFile('picture')) {
            $name = Str::limit($post->slug, 60, '').'-'.Str::lower(Str::random(5)).'.'.$request->file('picture')->extension();
            $request->file('picture')->move(public_path('media/blog'), $name);
            $post->cover = 'blog/'.$name;
        }
        $post->save();
        AuditLog::record('article.saved', $post->code, ['status' => $post->status]);
        if (! $wasLive && $post->isLive() && \App\Models\Setting::enabled('blog')) {
            rescue(fn () => IndexNow::submit([$post->pageUrl()]), null, false);
        }

        return redirect('/admin/articles')->with('status', $post->title.match (true) {
            $post->status === 'draft' => ': saved as a draft.',
            $post->isLive() => ' is on the blog.',
            default => ' goes on the blog '.$post->publish_at->copy()->setTimezone(self::TZ)->format('D d M, H:i').'.',
        });
    }

    public function destroy(Post $post)
    {
        abort_unless($post->type === 'article', 404);
        AuditLog::record('article.deleted', $post->code, ['title' => $post->title]);
        $post->delete();

        return redirect('/admin/articles')->with('status', $post->title.' deleted.');
    }

    /** "Question? | Answer" on each line. */
    public static function readFaq(string $text): ?array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) as $line) {
            [$q, $a] = array_map('trim', explode('|', $line, 2) + [1 => '']);
            if ($q !== '' && $a !== '') {
                $out[] = ['q' => $q, 'a' => $a];
            }
        }

        return $out ?: null;
    }

    public static function nextCode(): string
    {
        $n = Post::where('type', 'article')->pluck('code')->map(fn ($c) => preg_match('/^AR(\d+)$/', $c, $m) ? (int) $m[1] : 0)->max() ?? 0;
        do {
            $code = sprintf('AR%02d', ++$n);
        } while (Post::where('code', $code)->exists());

        return $code;
    }

    private function freeSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title) ?: 'makala', 100, '');

        return Post::where('slug', $base)->exists() ? $base.'-'.Str::lower(Str::random(4)) : $base;
    }
}
