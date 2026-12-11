<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Post;
use App\Models\PostTarget;
use App\Support\Caption;

/** Today's posts: what went out, what failed, and what to post by hand (with media + caption ready). */
class TodayController extends Controller
{
    public function index()
    {
        $posts = Post::with('targets')->where('type', 'social')
            ->whereBetween('publish_at', [now()->subDays(2)->startOfDay(), now()->addDays(7)->endOfDay()])
            ->orderBy('publish_at')->get();

        $captions = [];
        $media = [];
        foreach ($posts as $post) {
            foreach ($post->targets as $t) {
                $t->setRelation('post', $post);
                $captions[$t->id] = Caption::for($t);
                $media[$t->id] = $post->mediaFor($t->platform);
            }
        }

        return view('admin.today', compact('posts', 'captions', 'media'));
    }

    public function done(PostTarget $target)
    {
        abort_unless(in_array($target->status, ['manual', 'failed', 'held'], true), 422);
        $target->update(['status' => 'posted', 'posted_at' => now(), 'error' => null]);
        AuditLog::record('poster.done_by_hand', $target->post->code.' '.$target->platform);

        return back()->with('status', $target->post->code.' '.ucfirst($target->platform).': imewekwa kama imepostiwa.');
    }

    public function retry(PostTarget $target)
    {
        abort_unless(in_array($target->status, ['failed', 'held'], true), 422);
        $target->update(['status' => 'pending', 'attempts' => 0, 'error' => null, 'next_try_at' => null, 'remote_id' => null]);
        AuditLog::record('poster.retry', $target->post->code.' '.$target->platform);

        return back()->with('status', 'Itajaribiwa tena ndani ya dakika moja.');
    }
}
