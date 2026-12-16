<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Click;
use App\Models\Download;
use App\Models\InstallEvent;
use App\Models\Post;
use App\Models\PostTarget;
use App\Support\Caption;
use App\Support\Cta;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Every social post: calendar with filters, edit, pause, publish now, per-platform control, move a whole time slot. */
class PostsController extends Controller
{
    public const TZ = 'Africa/Dar_es_Salaam';

    /** Time-of-day groups, by East Africa hour. */
    public const SLOTS = ['morning' => 'Morning', 'afternoon' => 'Afternoon', 'evening' => 'Evening'];

    public static function slotOf(?\DateTimeInterface $at): ?string
    {
        if (! $at) {
            return null;
        }
        $h = (int) CarbonImmutable::instance($at)->setTimezone(self::TZ)->format('G');

        return $h < 11 ? 'morning' : ($h < 16 ? 'afternoon' : 'evening');
    }

    public function index(Request $request)
    {
        $f = [
            'when' => in_array($request->query('when'), ['upcoming', 'past', 'all'], true) ? $request->query('when') : 'upcoming',
            'product' => array_key_exists((string) $request->query('product'), Post::PRODUCTS) ? $request->query('product') : null,
            'slot' => array_key_exists((string) $request->query('slot'), self::SLOTS) ? $request->query('slot') : null,
            'status' => in_array($request->query('status'), ['draft', 'scheduled', 'published', 'problem'], true) ? $request->query('status') : null,
            'q' => trim((string) $request->query('q')),
        ];

        $q = Post::with('targets')->where('type', 'social');
        if ($f['when'] === 'upcoming') {
            $q->where(fn ($q) => $q->where('publish_at', '>=', now()->startOfDay())->orWhereNull('publish_at'))->orderBy('publish_at');
        } elseif ($f['when'] === 'past') {
            $q->where('publish_at', '<', now())->orderByDesc('publish_at');
        } else {
            $q->orderBy('publish_at');
        }
        if ($f['product']) {
            $q->where('product', $f['product']);
        }
        if ($f['status'] === 'problem') {
            $q->whereHas('targets', fn ($t) => $t->whereIn('status', ['failed', 'held', 'manual']));
        } elseif ($f['status']) {
            $q->where('status', $f['status']);
        }
        if ($f['q'] !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $f['q']).'%';
            $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('title', 'like', $like)->orWhere('caption', 'like', $like));
        }

        $posts = $q->get();
        if ($f['slot']) {
            $posts = $posts->filter(fn ($p) => self::slotOf($p->publish_at) === $f['slot'])->values();
        }
        $total = $posts->count();
        $page = max(1, (int) $request->query('page', 1));
        $per = 60;
        $shown = $posts->slice(($page - 1) * $per, $per);

        $clicks = Click::whereIn('code', $shown->pluck('code'))->selectRaw('code, count(*) as n')->groupBy('code')->pluck('n', 'code');
        $days = $shown->groupBy(fn ($p) => $p->publish_at ? $p->publish_at->copy()->setTimezone(self::TZ)->format('Y-m-d') : 'no-date');

        // Times in use by posts that have not gone out yet: the "move a slot" control works on these.
        $times = Post::where('type', 'social')->whereIn('status', ['scheduled', 'draft'])->where('publish_at', '>', now())
            ->pluck('publish_at')->map(fn ($t) => $t->copy()->setTimezone(self::TZ)->format('H:i'))->countBy()->sortKeys();

        return view('admin.posts', [
            'days' => $days, 'clicks' => $clicks, 'f' => $f, 'total' => $total, 'page' => $page,
            'pages' => max(1, (int) ceil($total / $per)), 'times' => $times,
        ]);
    }

    public function show(Post $post)
    {
        $post->load('targets');
        $captions = $media = [];
        foreach ($post->targets as $t) {
            $t->setRelation('post', $post);
            $captions[$t->id] = Caption::for($t);
            $media[$t->id] = $post->mediaFor($t->platform);
        }

        return view('admin.post', [
            'post' => $post, 'captions' => $captions, 'media' => $media,
            'ctas' => collect(Cta::LABELS)->map(fn ($l) => $l[1]),
            'clicks' => Click::where('code', $post->code)->selectRaw('platform, count(*) as n')->groupBy('platform')->orderByDesc('n')->pluck('n', 'platform'),
            'downloads' => Download::where('ref', $post->code)->count(),
            'installs' => InstallEvent::where('ref', $post->code)->where('event', 'install_registered')->count(),
            'bought' => InstallEvent::where('ref', $post->code)->where('event', 'licence_bought')->count(),
            'at' => $post->publish_at?->copy()->setTimezone(self::TZ),
        ]);
    }

    /** A post that already went out can still get its YouTube link: only our share page changes. */
    public function youtube(Request $request, Post $post)
    {
        $data = $request->validate(['youtube_url' => ['nullable', 'string', 'max:255', \App\Support\YouTube::rule()]]);
        $post->update(['youtube_url' => $data['youtube_url'] ?? null]);
        AuditLog::record('post.youtube', $post->code);

        return back()->with('status', $post->code.': YouTube link '.($post->youtube_url ? 'saved.' : 'removed.'));
    }

    public function update(Request $request, Post $post)
    {
        abort_if($post->status === 'published', 422, 'Already published; it cannot be changed.');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'caption' => ['required', 'string', 'max:5000'],
            'cta' => ['required', 'in:'.implode(',', array_keys(Cta::LABELS))],
            'cta_url' => ['nullable', 'required_if:cta,url', 'url:https', 'max:255'],
            'youtube_url' => ['nullable', 'string', 'max:255', \App\Support\YouTube::rule()],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ]);
        $at = CarbonImmutable::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['time'], self::TZ);
        $post->update([
            'title' => $data['title'], 'caption' => $data['caption'], 'cta' => $data['cta'],
            'cta_url' => $data['cta'] === 'url' ? $data['cta_url'] : null, 'publish_at' => $at->utc(),
        ] + ($request->has('youtube_url') ? ['youtube_url' => $data['youtube_url'] ?? null] : []));
        AuditLog::record('post.edited', $post->code, ['at' => $at->format('Y-m-d H:i')]);

        return redirect('/admin/posts/'.$post->id)->with('status', $post->code.' saved. It goes out '.$at->format('D d M, H:i').'.');
    }

    public function pause(Post $post)
    {
        abort_unless($post->status === 'scheduled', 422);
        $post->update(['status' => 'draft']);
        AuditLog::record('post.paused', $post->code);

        return back()->with('status', $post->code.' paused. It will not go out until you resume it.');
    }

    public function resume(Post $post)
    {
        abort_unless($post->status === 'draft', 422);
        $post->update(['status' => 'scheduled']);
        AuditLog::record('post.resumed', $post->code);
        $late = $post->publish_at && $post->publish_at->isPast();

        return back()->with('status', $post->code.' is back on the schedule.'.($late ? ' Its time has passed, so it goes out within a minute.' : ''));
    }

    public function publishNow(Post $post)
    {
        abort_unless(in_array($post->status, ['draft', 'scheduled'], true), 422);
        $post->update(['status' => 'scheduled', 'publish_at' => now()]);
        AuditLog::record('post.publish_now', $post->code);

        return back()->with('status', $post->code.' goes out within a minute'.(\App\Models\Setting::enabled('poster') ? '.' : ' — but turn the Auto-poster on first.'));
    }

    /** Move every post at one time of day (e.g. all 06:30 posts) to another time, same dates. */
    public function moveSlot(Request $request)
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:H:i'],
            'to' => ['required', 'date_format:H:i', 'different:from'],
        ]);
        [$h, $m] = array_map('intval', explode(':', $data['to']));
        $moved = 0;
        Post::where('type', 'social')->whereIn('status', ['scheduled', 'draft'])->where('publish_at', '>', now())->get()
            ->each(function (Post $p) use ($data, $h, $m, &$moved) {
                $local = CarbonImmutable::instance($p->publish_at)->setTimezone(self::TZ);
                if ($local->format('H:i') !== $data['from']) {
                    return;
                }
                $p->update(['publish_at' => $local->setTime($h, $m)->utc()]);
                $moved++;
            });
        AuditLog::record('posts.slot_moved', $data['from'].' -> '.$data['to'], ['posts' => $moved]);

        return back()->with('status', "$moved post(s) at {$data['from']} now go out at {$data['to']}.");
    }

    /** Pause or resume every future post at one time of day. */
    public function pauseSlot(Request $request)
    {
        $data = $request->validate(['time' => ['required', 'date_format:H:i'], 'do' => ['required', 'in:pause,resume']]);
        [$from, $to] = $data['do'] === 'pause' ? ['scheduled', 'draft'] : ['draft', 'scheduled'];
        $n = 0;
        Post::where('type', 'social')->where('status', $from)->where('publish_at', '>', now())->get()
            ->each(function (Post $p) use ($data, $to, &$n) {
                if (CarbonImmutable::instance($p->publish_at)->setTimezone(self::TZ)->format('H:i') === $data['time']) {
                    $p->update(['status' => $to]);
                    $n++;
                }
            });
        AuditLog::record('posts.slot_'.$data['do'], $data['time'], ['posts' => $n]);

        return back()->with('status', $data['do'] === 'pause'
            ? "$n post(s) at {$data['time']} paused."
            : "$n post(s) at {$data['time']} are back on the schedule.");
    }

    public function skip(PostTarget $target)
    {
        abort_unless(in_array($target->status, ['pending', 'manual', 'failed', 'held'], true), 422);
        $target->update(['status' => 'skipped']);
        AuditLog::record('target.skipped', $target->post->code.' '.$target->platform);

        return back()->with('status', $target->post->code.' will not go to '.ucfirst($target->platform).'.');
    }

    public function unskip(PostTarget $target)
    {
        abort_unless($target->status === 'skipped', 422);
        $target->update(['status' => 'pending', 'attempts' => 0, 'error' => null, 'next_try_at' => null]);
        AuditLog::record('target.unskipped', $target->post->code.' '.$target->platform);

        return back()->with('status', $target->post->code.' will go to '.ucfirst($target->platform).' again.');
    }

    /** A caption just for one platform (empty = use the post's caption). */
    public function caption(Request $request, PostTarget $target)
    {
        abort_if($target->status === 'posted', 422);
        $data = $request->validate(['caption' => ['nullable', 'string', 'max:5000']]);
        $target->update(['caption' => trim((string) ($data['caption'] ?? '')) ?: null]);
        AuditLog::record('target.caption', $target->post->code.' '.$target->platform);

        return back()->with('status', ucfirst($target->platform).': caption saved.');
    }
}
