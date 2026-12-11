<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformAccount;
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

        return view('admin.tiktok-post', [
            'account' => $account,
            'creator' => $info['data'],
            'blocked' => $info['error'] !== 'ok' ? $this->tiktok->explain($info['error'], $info['message']) : null,
            'title' => (string) $request->query('caption', ''),
            'maxMb' => config('hub.tiktok.max_upload_mb'),
            'mode' => $this->tiktok->mode(),
        ]);
    }

    public function store(Request $request)
    {
        $account = PlatformAccount::for('tiktok');
        abort_unless($account, 404);
        $maxKb = config('hub.tiktok.max_upload_mb') * 1024;

        $data = $request->validate([
            'video' => "required|file|mimetypes:video/mp4,video/quicktime,video/webm|max:$maxKb",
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

        $file = $request->file('video');
        try {
            $publishId = $this->tiktok->postVideo($account, $postInfo, $file->getRealPath(), $file->getMimeType(), $file->getSize());
        } catch (Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        AuditLog::record('tiktok.posted', $publishId, ['privacy' => $data['privacy_level'], 'size' => $file->getSize()]);

        return redirect('/admin/tiktok/status/'.urlencode($publishId));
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
