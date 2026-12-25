<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformAccount;
use App\Models\PostTarget;
use App\Support\Caption;
use App\Services\TikTok;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Connect TikTok and publish a video, following TikTok's Content Sharing Guidelines:
 * latest creator info on every render, no default privacy, interactions off by default,
 * commercial disclosure, the Music Usage declaration, a preview, and posting only on the
 * owner's explicit tap.
 */
class TikTokController extends Controller
{
    public function __construct(private TikTok $tiktok) {}

    public function connect(Request $request)
    {
        if (! $this->tiktok->configured()) {
            return redirect('/admin')->with('error', 'TikTok keys are not set on the server ('.$this->tiktok->mode().').');
        }
        $state = Str::random(40);
        $request->session()->put('tiktok_state', $state);

        return redirect()->away($this->tiktok->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $expected = $request->session()->pull('tiktok_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect('/admin')->with('error', 'TikTok connection expired. Press Connect again.');
        }
        if ($request->query('error') || ! $request->query('code')) {
            return redirect('/admin')->with('error', 'TikTok connection cancelled: '.($request->query('error_description') ?: $request->query('error') ?: 'no code'));
        }

        try {
            $account = $this->tiktok->connect((string) $request->query('code'));
        } catch (Throwable $e) {
            return redirect('/admin')->with('error', $e->getMessage());
        }
        AuditLog::record('platform.connected', 'tiktok', ['name' => $account->name, 'mode' => $this->tiktok->mode()]);

        return redirect('/admin/tiktok/post')->with('status', 'TikTok connected'.($account->name ? ' as '.$account->name : '').'.');
    }

    public function disconnect()
    {
        if ($account = PlatformAccount::for('tiktok')) {
            $this->tiktok->disconnect($account);
            AuditLog::record('platform.disconnected', 'tiktok');
        }

        return redirect('/admin')->with('status', 'TikTok disconnected.');
    }

    public function create(Request $request)
    {
        $account = PlatformAccount::for('tiktok');
        if (! $account) {
            return redirect('/admin')->with('error', 'Connect TikTok first.');
        }

        try {
            $info = $this->tiktok->creatorInfo($account);
        } catch (Throwable $e) {
            return redirect('/admin')->with('error', $e->getMessage());
        }
        $target = $this->target($request->query('target'));
        $file = $target?->post->tiktokVideo();

        return view('admin.tiktok-post', [
            'target' => $target,
            'serverVideo' => $file ? rtrim(config('site.url'), '/').'/media/'.ltrim($file, '/') : null,
            'account' => $account,
            'creator' => $info['data'],
            'blocked' => $info['error'] !== 'ok' ? $this->tiktok->explain($info['error'], $info['message']) : null,
            'title' => $target ? Caption::for($target) : (string) $request->query('caption', ''),
            'maxMb' => config('hub.tiktok.max_upload_mb'),
            'mode' => $this->tiktok->mode(),
        ]);
    }

    public function store(Request $request)
    {
        $account = PlatformAccount::for('tiktok');
        abort_unless($account, 404);
        $maxKb = config('hub.tiktok.max_upload_mb') * 1024;

        $target = $this->target($request->input('target'));
        $serverFile = ($p = $target?->post->tiktokVideo()) ? public_path('media/'.$p) : null;

        $data = $request->validate([
            'video' => ($serverFile ? 'nullable' : 'required')."|file|mimetypes:video/mp4,video/quicktime,video/webm|max:$maxKb",
            'title' => 'nullable|string|max:2200',
            'privacy_level' => 'required|string',
            'allow_comment' => 'nullable|boolean',
            'allow_duet' => 'nullable|boolean',
            'allow_stitch' => 'nullable|boolean',
            'disclose' => 'nullable|boolean',
            'your_brand' => 'nullable|boolean',
            'branded_content' => 'nullable|boolean',
        ], ['privacy_level.required' => 'Choose who can see this video.']);

        // Re-check against the latest creator info: TikTok may have changed it since the page loaded.
        $info = $this->tiktok->creatorInfo($account);
        if ($info['error'] !== 'ok') {
            return back()->withInput()->with('error', $this->tiktok->explain($info['error'], $info['message']));
        }
        $creator = $info['data'];
        if (! in_array($data['privacy_level'], $creator['privacy_level_options'] ?? [], true)) {
            return back()->withInput()->with('error', 'That privacy choice is not available for this account. Choose again.');
        }

        $disclose = $request->boolean('disclose');
        $yourBrand = $disclose && $request->boolean('your_brand');
        $branded = $disclose && $request->boolean('branded_content');
        if ($disclose && ! $yourBrand && ! $branded) {
            return back()->withInput()->with('error', 'You need to indicate if your content promotes yourself, a third party, or both.');
        }
        if ($branded && $data['privacy_level'] === 'SELF_ONLY') {
            return back()->withInput()->with('error', 'Branded content visibility cannot be set to private.');
        }

        $postInfo = [
            'title' => (string) ($data['title'] ?? ''),
            'privacy_level' => $data['privacy_level'],
            'disable_comment' => ! empty($creator['comment_disabled']) || ! $request->boolean('allow_comment'),
            'disable_duet' => ! empty($creator['duet_disabled']) || ! $request->boolean('allow_duet'),
            'disable_stitch' => ! empty($creator['stitch_disabled']) || ! $request->boolean('allow_stitch'),
            'brand_organic_toggle' => $yourBrand,
            'brand_content_toggle' => $branded,
        ];

        // A chosen file wins; else the post's own video from the Today page.
        $file = $request->file('video');
        [$path, $mime, $size] = $file ? [$file->getRealPath(), $file->getMimeType(), $file->getSize()]
            : [$serverFile, 'video/mp4', (int) filesize($serverFile)];
        try {
            $publishId = $this->tiktok->postVideo($account, $postInfo, $path, $mime, $size);
        } catch (Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        AuditLog::record('tiktok.posted', $publishId, ['privacy' => $data['privacy_level'], 'size' => $size, 'post' => $target?->post->code]);
        $target?->update(['status' => 'posted', 'posted_at' => now(), 'error' => null, 'remote_id' => $publishId]);

        return redirect('/admin/tiktok/status/'.urlencode($publishId));
    }

    /** The standing choices automatic TikTok posts use. Nothing posts by itself until the owner saves them. */
    public function auto()
    {
        $saved = \App\Services\Poster::tiktokChoices();

        return view('admin.tiktok-auto', [
            'saved' => $saved,
            'c' => $saved ?? ['privacy_level' => 'PUBLIC_TO_EVERYONE', 'allow_comment' => true, 'allow_duet' => true, 'allow_stitch' => true,
                'disclose' => true, 'your_brand' => true, 'branded_content' => false],
            'on' => \App\Models\Setting::enabled('tiktok_auto'),
            'account' => PlatformAccount::for('tiktok'),
            'mode' => $this->tiktok->mode(),
        ]);
    }

    public function saveAuto(Request $request)
    {
        $data = $request->validate([
            'privacy_level' => 'required|in:PUBLIC_TO_EVERYONE,MUTUAL_FOLLOW_FRIENDS,FOLLOWER_OF_CREATOR',
        ], ['privacy_level.required' => 'Choose who can see the videos.']);
        $disclose = $request->boolean('disclose');
        $c = $data + [
            'allow_comment' => $request->boolean('allow_comment'),
            'allow_duet' => $request->boolean('allow_duet'),
            'allow_stitch' => $request->boolean('allow_stitch'),
            'disclose' => $disclose,
            'your_brand' => $disclose && $request->boolean('your_brand'),
            'branded_content' => $disclose && $request->boolean('branded_content'),
        ];
        if ($disclose && ! $c['your_brand'] && ! $c['branded_content']) {
            return back()->withInput()->with('error', 'You need to indicate if your content promotes yourself, a third party, or both.');
        }
        \App\Models\Setting::put('tiktok.auto_choices', json_encode($c));
        \App\Models\Setting::put('switch.tiktok_auto', $request->boolean('on') ? '1' : '0');
        AuditLog::record('tiktok.auto_saved', 'tiktok', $c + ['on' => $request->boolean('on')]);

        return redirect('/admin/tiktok/auto')->with('status', $request->boolean('on')
            ? 'Saved. Scheduled TikTok videos now go out by themselves with these choices.'
            : 'Saved. TikTok stays on the Today page until you turn it on.');
    }

    /** A TikTok target of a scheduled post that still waits for a person, or null. */
    private function target(mixed $id): ?PostTarget
    {
        $t = $id ? PostTarget::with('post')->where('platform', 'tiktok')->find((int) $id) : null;

        return $t && $t->needsHand() ? $t : null;
    }

    public function status(Request $request, string $publishId)
    {
        $account = PlatformAccount::for('tiktok');
        abort_unless($account, 404);

        if ($request->wantsJson()) {
            try {
                return response()->json($this->tiktok->status($account, $publishId));
            } catch (Throwable $e) {
                return response()->json(['status' => 'ERROR', 'fail_reason' => $e->getMessage()]);
            }
        }

        return view('admin.tiktok-status', ['publishId' => $publishId, 'account' => $account]);
    }
}
