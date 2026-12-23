<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\PostTarget;
use App\Services\GoogleBusiness;
use App\Support\Caption;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Connect Google Business Profile, choose the business, and add it to the scheduled posts. */
class GoogleBusinessController extends Controller
{
    public function __construct(private GoogleBusiness $google) {}

    public function connect(Request $request)
    {
        if (! $this->google->configured()) {
            return redirect('/admin#accounts')->with('error', 'GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET are not set on the server.');
        }
        $state = Str::random(40);
        $request->session()->put('google_state', $state);

        return redirect()->away($this->google->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $expected = $request->session()->pull('google_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect('/admin#accounts')->with('error', 'Google connection expired. Press Connect again.');
        }
        if (! $request->query('code')) {
            return redirect('/admin#accounts')->with('error', 'Google connection cancelled: '.($request->query('error') ?: 'no code'));
        }
        try {
            $this->google->connect((string) $request->query('code'));
        } catch (Throwable $e) {
            return redirect('/admin#accounts')->with('error', $e->getMessage());
        }
        AuditLog::record('platform.connected', 'google');

        return redirect('/admin/connect/google/business');
    }

    public function businesses()
    {
        $acc = PlatformAccount::for('google');
        abort_unless($acc, 404);
        try {
            $locations = $this->google->locations($acc);
        } catch (Throwable $e) {
            return redirect('/admin#accounts')->with('error', $e->getMessage());
        }

        return view('admin.google-business', ['locations' => $locations, 'current' => $acc->extra['location'] ?? null]);
    }

    public function choose(Request $request)
    {
        $acc = PlatformAccount::for('google');
        abort_unless($acc, 404);
        $data = $request->validate(['location' => 'required|string|max:120']);
        try {
            $pick = collect($this->google->locations($acc))->firstWhere('location', $data['location']);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        if (! $pick) {
            return back()->with('error', 'Pick one of your businesses.');
        }
        $acc->name = $pick['title'];
        $acc->extra = array_merge($acc->extra ?? [], ['account' => $pick['account'], 'location' => $pick['location'], 'business' => $pick['title']]);
        $acc->save();

        $added = self::addToScheduledPosts();
        AuditLog::record('platform.business_chosen', 'google', ['business' => $pick['title'], 'posts_added' => $added]);

        return redirect('/admin#accounts')->with('status', 'Google Business Profile connected: '.$pick['title'].'. '
            .$added.' scheduled post(s) will also go there.');
    }

    /** Every scheduled social post that will still publish gets a Google target (posts already out are left alone). */
    public static function addToScheduledPosts(): int
    {
        $added = 0;
        Post::where('type', 'social')->where('status', 'scheduled')->where('publish_at', '>', now())
            ->each(function (Post $post) use (&$added) {
                $t = $post->targets()->firstOrCreate(['platform' => 'google'], ['status' => 'pending']);
                if ($t->wasRecentlyCreated) {
                    $added++;
                } elseif ($t->status === 'skipped' && in_array($t->error, [null, \App\Services\Poster::GOOGLE_NOT_CONNECTED], true)) {
                    // Skipped only because Google was not connected yet: switch it on.
                    $t->update(['status' => 'pending']);
                    $added++;
                }
            });

        return $added;
    }

    /** Post the next scheduled post to Google now, to prove the connection works. */
    public function test()
    {
        $acc = PlatformAccount::for('google');
        abort_unless($acc, 404);
        if (empty($acc->extra['location'])) {
            return redirect('/admin/connect/google/business')->with('error', 'Pick your business first.');
        }
        $target = PostTarget::where('platform', 'google')->where('status', 'pending')
            ->whereHas('post', fn ($q) => $q->where('status', 'scheduled')->where('publish_at', '>', now()))
            ->with('post')->get()->sortBy(fn ($t) => $t->post->publish_at)->first();
        if (! $target) {
            return redirect('/admin#accounts')->with('error', 'No scheduled post to test with.');
        }
        $post = $target->post;
        $media = $post->mediaFor('google');
        try {
            [$id, $link] = $this->google->post($acc, Caption::for($target), ($media['kind'] ?? null) === 'image' ? $media['url'] : null, $post->goUrl('google'), $post->lang);
        } catch (Throwable $e) {
            return redirect('/admin#accounts')->with('error', $e->getMessage());
        }
        // Already out on Google: it must not go out again at its scheduled time.
        $target->update(['status' => 'posted', 'remote_id' => $id, 'permalink' => $link, 'error' => null, 'posted_at' => now(), 'next_try_at' => null]);
        AuditLog::record('platform.test_post', $post->code.' google', ['id' => $id]);

        return redirect('/admin#accounts')->with('status', 'Posted '.$post->code.' on Google Business Profile now (it will not post again at its scheduled time).');
    }

    public function disconnect()
    {
        PlatformAccount::where('platform', 'google')->delete();
        AuditLog::record('platform.disconnected', 'google');

        return redirect('/admin#accounts')->with('status', 'Google Business Profile disconnected. Its posts wait on the hand-posting list.');
    }
}
