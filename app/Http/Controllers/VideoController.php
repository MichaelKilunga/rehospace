<?php

namespace App\Http\Controllers;

use App\Models\LearnCourse;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Video;
use App\Support\SitePage;
use App\Support\YouTube;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** /videos: every video of ours on YouTube, from the recording list, posts and free lessons (switch "videos"). */
class VideoController extends Controller
{
    public function index(Request $request, string $lang)
    {
        abort_unless(Setting::enabled('videos'), 404);
        $sw = $lang === 'sw';
        $all = self::all();
        $product = is_string($request->query('product')) && $all->contains('product', $request->query('product')) ? $request->query('product') : null;

        $title = $sw ? 'Video za Mafunzo ya Biashara na Mifumo | RehoSpace' : 'Videos: Running Your Business with Our Systems | RehoSpace';
        $desc = $sw ? 'Tazama jinsi mifumo ya RehoSpace inavyofanya kazi: duka, duka la dawa, daycare na SMS kwa wingi. Video fupi za Kiswahili.'
            : 'See how RehoSpace systems work: shops, pharmacies, daycares and bulk SMS. Short videos, mostly in Kiswahili.';

        return SitePage::response($lang, 'videos', $title, $desc, view('hub.videos', [
            'sw' => $sw, 'product' => $product, 'products' => $all->pluck('product')->unique()->values(),
            'videos' => $product ? $all->where('product', $product)->values() : $all,
        ])->render());
    }

    /** Is there anything to show? (The footer link waits for the first video.) */
    public static function any(): bool
    {
        return \Illuminate\Support\Facades\Cache::remember('videos.any', 300, fn () => self::all()->isNotEmpty());
    }

    /** Newest first, one entry per YouTube video. */
    public static function all(): Collection
    {
        $row = fn (?string $url, string $title, ?string $text, ?string $product, $at, ?string $link) => ($id = YouTube::id($url))
            ? ['id' => $id, 'title' => $title, 'text' => Str::limit(trim(strip_tags((string) $text)), 160), 'product' => $product ?: 'rehospace', 'at' => $at, 'link' => $link] : null;

        $videos = Video::live()->get()->map(fn (Video $v) => $row($v->youtube_url, $v->title, $v->summary, $v->product, $v->published_at, null));
        $posts = Setting::enabled('blog')
            ? Post::live()->whereNotNull('youtube_url')->get()->map(fn (Post $p) => $row($p->youtube_url, $p->title, $p->summary, $p->product, $p->publish_at,
                $p->type === 'social' ? '/p/'.$p->code : ($p->lang === 'sw' ? '/sw' : '').'/blog/'.$p->slug)) : collect();
        $lessons = Setting::enabled('learning')
            ? LearnCourse::where('status', 'published')->get()->flatMap(fn ($c) => collect($c->liveLessons())->map(fn ($l) => $row($l->video_url, $l->title, $l->summary, null, $l->published_at, $c->url().'/'.$l->slug))) : collect();

        return $videos->concat($posts)->concat($lessons)->filter()->unique('id')->sortByDesc('at')->values();
    }
}
