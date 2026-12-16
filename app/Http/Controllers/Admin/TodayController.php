<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\PostTarget;
use App\Support\Caption;
use Illuminate\Http\Request;

/** Today's posts: what went out, what failed, and what to post by hand (with media + caption ready). */
class TodayController extends Controller
{
    public function index(Request $request)
    {
        $start = now()->timezone(PostsController::TZ)->startOfDay()->utc();
        $end = $start->copy()->addDay();

        // Two days back to a week ahead, plus anything older that still waits for a person.
        $posts = Post::with('targets')->where('type', 'social')
            ->where(fn ($q) => $q->whereBetween('publish_at', [$start->copy()->subDays(2), $end->copy()->addDays(7)])
                ->orWhere(fn ($o) => $o->where('publish_at', '<', $start)
                    ->whereHas('targets', fn ($t) => $t->whereIn('status', PostTarget::NEEDS_HAND))))
            ->orderBy('publish_at')->get();

        $captions = $media = [];
        foreach ($posts as $post) {
            foreach ($post->targets as $t) {
                $t->setRelation('post', $post);
                $captions[$t->id] = Caption::for($t);
                $media[$t->id] = $post->mediaFor($t->platform);
            }
        }

        $open = fn (Post $p) => $p->targets->contains(fn ($t) => $t->needsHand());
        $today = $posts->filter(fn ($p) => $p->publish_at >= $start && $p->publish_at < $end);
        $before = $posts->filter(fn ($p) => $p->publish_at < $start)->reverse();
        $groups = collect([
            'Today' => $today,
            'Earlier, still to do' => $before->filter($open),
            'Coming up' => $posts->filter(fn ($p) => $p->publish_at >= $end),
            'Earlier, finished' => $before->reject($open),
        ])->filter->isNotEmpty();

        // The post asked for, else the first one with work to do, else the next one today.
        $order = collect($groups->flatMap(fn ($g) => $g->values()->all())->all());
        $todo = $order->filter($open)->values();
        $chosen = $order->firstWhere('id', (int) $request->query('post')) ?? $todo->first()
            ?? $today->first(fn ($p) => $p->publish_at->isFuture()) ?? $today->last() ?? $order->first();

        return view('admin.today', [
            'groups' => $groups, 'posts' => $order, 'chosen' => $chosen, 'todo' => $todo, 'captions' => $captions, 'media' => $media,
            'left' => $posts->sum(fn ($p) => $p->targets->filter(fn ($t) => $t->needsHand())->count()),
            'live' => $posts->contains(fn ($p) => $p->publish_at->isPast() && $p->status !== 'draft' && $p->targets->contains(fn ($t) => in_array($t->status, ['pending', 'posting'], true))),
            'facebookPage' => PlatformAccount::for('facebook')?->remote_id,
        ]);
    }

    public function done(PostTarget $target)
    {
        abort_unless($target->needsHand(), 422);
        $target->update(['status' => 'posted', 'posted_at' => now(), 'error' => null]);
        AuditLog::record('poster.done_by_hand', $target->post->code.' '.$target->platform);

        return back()->with('status', $target->post->code.' '.ucfirst($target->platform).': marked as posted.');
    }

    /** Every platform of this post that says "Post by hand" has been posted. Failed and held ones stay. */
    public function doneAll(Post $post)
    {
        $list = $post->targets()->where('status', 'manual')->get();
        abort_if($list->isEmpty(), 422);
        foreach ($list as $t) {
            $t->update(['status' => 'posted', 'posted_at' => now(), 'error' => null]);
            AuditLog::record('poster.done_by_hand', $post->code.' '.$t->platform);
        }

        return back()->with('status', $post->code.': '.$list->map(fn ($t) => ucfirst($t->platform))->implode(', ').' marked as posted.');
    }

    public function retry(PostTarget $target)
    {
        abort_unless($target->canRetry(), 422);
        $target->update(['status' => 'pending', 'attempts' => 0, 'error' => null, 'next_try_at' => null, 'remote_id' => null]);
        AuditLog::record('poster.retry', $target->post->code.' '.$target->platform);

        return back()->with('status', 'It will be tried again within a minute. The page updates by itself.');
    }
}
