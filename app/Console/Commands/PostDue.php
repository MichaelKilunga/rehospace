<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Setting;
use App\Models\User;
use App\Services\Poster;
use App\Services\Sms;
use Illuminate\Console\Command;

/** Every minute: publish what is due, retry what failed, tell the owner what to post by hand. */
class PostDue extends Command
{
    protected $signature = 'hub:post-due';

    protected $description = 'Publish due social posts and queue the hand-posted ones';

    public function handle(Poster $poster, Sms $sms, \App\Services\Music $music): int
    {
        if (! Setting::enabled('poster')) {
            return self::SUCCESS;
        }

        $due = Post::where('type', 'social')->where('status', 'scheduled')->where('publish_at', '<=', now())->get();
        foreach ($due as $post) {
            rescue(fn () => $music->prepare($post));   // usually done hours ago; never stops a post
            $post->update(['status' => 'published', 'published_at' => $post->publish_at]);
        }
        if ($due->isNotEmpty() && Setting::enabled('blog')) {
            \App\Support\IndexNow::submit($due->map(fn ($p) => $p->shareUrl())->all());
        }

        $targets = PostTarget::with('post')
            ->whereHas('post', fn ($q) => $q->where('type', 'social')->where('status', 'published'))
            ->where(function ($q) {
                $q->where('status', 'pending')->orWhere('status', 'posting');
            })
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))
            ->orderBy('id')->limit(50)->get();

        $manualBefore = $targets->where('status', 'pending')->pluck('id');
        foreach ($targets as $t) {
            $poster->run($t);
        }

        // One SMS per post for the platforms posted by hand.
        $newManual = PostTarget::with('post')->whereIn('id', $manualBefore)->where('status', 'manual')->get()->groupBy('post_id');
        $staff = $newManual->isEmpty() ? collect() : $this->handPosters();
        foreach ($newManual as $list) {
            $post = $list->first()->post;
            $platforms = $list->pluck('platform')->map(fn ($p) => ucfirst($p))->implode(', ');
            $sms->owner("RehoSpace {$post->code} is ready. Post by hand on: $platforms. ".rtrim(config('site.url'), '/').'/admin/today', 'manual-'.$post->code);
            foreach ($staff as $u) {
                $sms->send($u->phone, "RehoSpace {$post->code} is ready. Post by hand on: $platforms. ".rtrim(config('site.url'), '/').'/admin/today', 'manual-'.$post->code.'-u'.$u->id);
            }
            AuditLog::record('poster.manual_ready', $post->code, ['platforms' => $platforms]);
        }

        return self::SUCCESS;
    }

    /** Staff who asked for an SMS when a post needs hand-posting (and may open Today). */
    private function handPosters()
    {
        if (! Setting::enabled('staff_access')) {
            return collect();
        }

        return User::with('role')->where('active', true)->where('sms_hand_posting', true)->whereNotNull('phone')->get()
            ->filter(fn (User $u) => $u->role && $u->role->level('today') !== 'none');
    }
}
