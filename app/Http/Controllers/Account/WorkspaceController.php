<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Models\WorkspaceAccount;
use App\Models\WorkspacePost;
use App\Services\TikTok;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * RehoSpace Workspace for customers (/account/workspace, Swahili at /sw/account/workspace).
 * TikTok first: the customer connects their own TikTok account and schedules video posts. Each post is
 * made on a page that follows TikTok's Content Sharing Guidelines (live creator info, no default privacy,
 * interactions off by default, commercial disclosure, the declarations, a preview), and the workspace
 * publishes it at the time the customer chose.
 */
class WorkspaceController extends Controller
{
    public const TZ = 'Africa/Dar_es_Salaam';

    public const MAX_DAYS_AHEAD = 60;

    public function __construct(private TikTok $tiktok) {}

    public function index(Request $request, string $lang)
    {
        if (! $c = $this->customer()) {
            return redirect($this->base($lang).'/account');
        }
        $sw = $lang === 'sw';
        $accounts = WorkspaceAccount::where('customer_id', $c->id)->orderBy('platform')->get();
        $upcoming = WorkspacePost::with('account')->where('customer_id', $c->id)->whereIn('status', WorkspacePost::OPEN)->orderBy('publish_at')->limit(50)->get();
        $recent = WorkspacePost::with('account')->where('customer_id', $c->id)->whereNotIn('status', WorkspacePost::OPEN)->latest('publish_at')->limit(20)->get();

        return $this->page($lang, $sw ? 'Workspace yangu' : 'My workspace',
            $sw ? 'Chapisha kwenye TikTok yako kwa wakati unaochagua.' : 'Post to your TikTok at the time you choose.',
            view('hub.workspace', ['sw' => $sw, 'b' => $this->base($lang), 'customer' => $c, 'accounts' => $accounts,
                'upcoming' => $upcoming, 'recent' => $recent, 'mode' => $this->tiktok->mode()])->render());
    }

    public function connect(Request $request, string $lang)
    {
        if (! $this->customer()) {
            return redirect($this->base($lang).'/account');
        }
        if (! $this->tiktok->configured()) {
            return redirect($this->base($lang).'/account/workspace')->with('error', $lang === 'sw' ? 'TikTok bado haijawekwa. Jaribu baadaye.' : 'TikTok is not set up yet. Try later.');
        }
        $state = Str::random(40);
        $request->session()->put('ws_tiktok', ['state' => $state, 'lang' => $lang]);

        return redirect()->away($this->tiktok->authorizeUrl($state, $this->tiktok->workspaceRedirectUri()));
    }

    /** One callback address for both languages (it must match TikTok's registered redirect URI). */
    public function callback(Request $request)
    {
        $flow = $request->session()->pull('ws_tiktok', []);
        $lang = ($flow['lang'] ?? 'sw') === 'en' ? 'en' : 'sw';
        $sw = $lang === 'sw';
        $back = $this->base($lang).'/account/workspace';
        if (! $c = $this->customer()) {
            return redirect($this->base($lang).'/account');
        }
        if (empty($flow['state']) || ! hash_equals($flow['state'], (string) $request->query('state'))) {
            return redirect($back)->with('error', $sw ? 'Muda wa kuunganisha umeisha. Bonyeza "Unganisha TikTok" tena.' : 'The connection expired. Press "Connect TikTok" again.');
        }
        if ($request->query('error') || ! $request->query('code')) {
            return redirect($back)->with('error', $sw ? 'Hukuruhusu TikTok kuunganishwa.' : 'TikTok was not connected.');
        }
        try {
            $account = $this->tiktok->connectWorkspace($c, (string) $request->query('code'));
        } catch (Throwable $e) {
            return redirect($back)->with('error', $e->getMessage());
        }
        CustomerProduct::firstOrCreate(
            ['product_key' => 'workspace', 'external_ref' => 'customer:'.$c->id],
            ['customer_id' => $c->id, 'label' => 'TikTok', 'status' => 'trial', 'open_url' => rtrim(config('site.url'), '/').'/account/workspace', 'linked_by' => 'auto', 'reported_at' => now()]
        );
        AuditLog::record('workspace.connected', 'customer '.$c->id, ['platform' => 'tiktok', 'name' => $account->name]);

        return redirect($back)->with('status', ($sw ? 'TikTok imeunganishwa' : 'TikTok connected').($account->name ? ': '.$account->name : '').'.');
    }

    public function disconnect(Request $request, string $lang, int $account)
    {
        $c = $this->customer();
        $acc = $c ? WorkspaceAccount::where('customer_id', $c->id)->findOrFail($account) : abort(404);
        WorkspacePost::where('workspace_account_id', $acc->id)->where('status', 'scheduled')->update(['status' => 'cancelled', 'error' => 'TikTok was disconnected.']);
        $this->tiktok->disconnect($acc);
        AuditLog::record('workspace.disconnected', 'customer '.$c->id, ['platform' => 'tiktok']);

        return redirect($this->base($lang).'/account/workspace')->with('status', $lang === 'sw' ? 'TikTok imeondolewa. Posti zilizopangwa zimesitishwa.' : 'TikTok disconnected. Scheduled posts were cancelled.');
    }

    public function create(Request $request, string $lang, int $account)
    {
        $c = $this->customer();
        $acc = $c ? WorkspaceAccount::where('customer_id', $c->id)->findOrFail($account) : abort(404);
        $sw = $lang === 'sw';
        try {
            $info = $this->tiktok->creatorInfo($acc);
        } catch (Throwable $e) {
            return redirect($this->base($lang).'/account/workspace')->with('error', $e->getMessage());
        }

        return $this->page($lang, $sw ? 'Posti mpya ya TikTok' : 'New TikTok post', $sw ? 'Video, maelezo na wakati wa kuchapisha.' : 'Video, caption and when to post.',
            view('hub.workspace-post', [
                'sw' => $sw, 'b' => $this->base($lang), 'account' => $acc, 'creator' => $info['data'],
                'blocked' => $info['error'] !== 'ok' ? $this->tiktok->explain($info['error'], $info['message']) : null,
                'maxMb' => (int) config('hub.tiktok.max_upload_mb'), 'mode' => $this->tiktok->mode(),
                'minWhen' => now(self::TZ)->format('Y-m-d\TH:i'), 'maxWhen' => now(self::TZ)->addDays(self::MAX_DAYS_AHEAD)->format('Y-m-d\TH:i'),
            ])->render());
    }

    public function store(Request $request, string $lang, int $account)
    {
        $c = $this->customer();
        $acc = $c ? WorkspaceAccount::where('customer_id', $c->id)->findOrFail($account) : abort(404);
        $sw = $lang === 'sw';
        $maxKb = (int) config('hub.tiktok.max_upload_mb') * 1024;

        $data = $request->validate([
            'video' => "required|file|mimetypes:video/mp4,video/quicktime,video/webm|max:$maxKb",
            'title' => 'nullable|string|max:2200',
            'privacy_level' => 'required|string|max:40',
            'when' => 'required|in:now,later',
            'publish_at' => 'required_if:when,later|nullable|date_format:Y-m-d\TH:i',
            'consent' => 'accepted',
        ], $sw ? [
            'video.required' => 'Chagua video.', 'video.max' => 'Video ni kubwa mno.', 'video.mimetypes' => 'Video iwe MP4, MOV au WebM.',
            'privacy_level.required' => 'Chagua nani anaweza kuona video hii.', 'publish_at.required_if' => 'Chagua tarehe na saa.',
            'consent.accepted' => 'Kubali masharti ya TikTok kabla ya kupanga posti.',
        ] : ['privacy_level.required' => 'Choose who can see this video.', 'consent.accepted' => "Agree to TikTok's terms before scheduling the post."]);

        // TikTok rules: the latest creator info decides what is allowed.
        $info = $this->tiktok->creatorInfo($acc);
        if ($info['error'] !== 'ok') {
            return back()->withInput()->with('error', $this->tiktok->explain($info['error'], $info['message']));
        }
        $creator = $info['data'];
        if (! in_array($data['privacy_level'], $creator['privacy_level_options'] ?? [], true)) {
            return back()->withInput()->with('error', $sw ? 'Chaguo hilo la nani anaona halipo kwa akaunti hii. Chagua tena.' : 'That privacy choice is not available for this account. Choose again.');
        }
        $disclose = $request->boolean('disclose');
        $yourBrand = $disclose && $request->boolean('your_brand');
        $branded = $disclose && $request->boolean('branded_content');
        if ($disclose && ! $yourBrand && ! $branded) {
            return back()->withInput()->with('error', $sw ? 'Onyesha kama video inatangaza biashara yako, ya mtu mwingine, au zote.' : 'You need to indicate if your content promotes yourself, a third party, or both.');
        }
        if ($branded && $data['privacy_level'] === 'SELF_ONLY') {
            return back()->withInput()->with('error', $sw ? 'Maudhui ya chapa (branded content) hayawezi kuwa "Mimi tu".' : 'Branded content visibility cannot be set to private.');
        }

        $when = $data['when'] === 'now' ? now() : Carbon::createFromFormat('Y-m-d\TH:i', $data['publish_at'], self::TZ)->utc();
        if ($when->lt(now()->subMinutes(5)) || $when->gt(now()->addDays(self::MAX_DAYS_AHEAD))) {
            return back()->withInput()->with('error', $sw ? 'Chagua wakati ujao, ndani ya siku '.self::MAX_DAYS_AHEAD.'.' : 'Choose a time in the future, within '.self::MAX_DAYS_AHEAD.' days.');
        }

        $file = $request->file('video');
        $ext = strtolower($file->guessExtension() ?: 'mp4');
        $path = 'workspace/'.$c->id.'/'.Str::uuid().'.'.$ext;
        $file->storeAs(dirname($path), basename($path), 'local');

        $post = WorkspacePost::create([
            'customer_id' => $c->id, 'workspace_account_id' => $acc->id, 'platform' => 'tiktok',
            'caption' => (string) ($data['title'] ?? ''), 'media_path' => $path, 'media_mime' => $file->getMimeType(), 'media_size' => $file->getSize(),
            'settings' => [
                'privacy_level' => $data['privacy_level'],
                'disable_comment' => ! empty($creator['comment_disabled']) || ! $request->boolean('allow_comment'),
                'disable_duet' => ! empty($creator['duet_disabled']) || ! $request->boolean('allow_duet'),
                'disable_stitch' => ! empty($creator['stitch_disabled']) || ! $request->boolean('allow_stitch'),
                'brand_organic_toggle' => $yourBrand,
                'brand_content_toggle' => $branded,
            ],
            'confirmed_at' => now(), 'publish_at' => $when, 'status' => 'scheduled',
        ]);
        AuditLog::record('workspace.post_scheduled', 'customer '.$c->id, ['post' => $post->id, 'at' => $when->toIso8601String(), 'privacy' => $data['privacy_level']]);

        return redirect($this->base($lang).'/account/workspace')->with('status', $data['when'] === 'now'
            ? ($sw ? 'Inatumwa kwa TikTok sasa. Inaweza kuchukua dakika chache kuonekana.' : 'Sending to TikTok now. It may take a few minutes to appear.')
            : ($sw ? 'Imepangwa: '.$when->copy()->timezone(self::TZ)->format('d/m/Y H:i').'.' : 'Scheduled for '.$when->copy()->timezone(self::TZ)->format('d/m/Y H:i').'.'));
    }

    public function cancel(Request $request, string $lang, int $post)
    {
        $c = $this->customer();
        $p = $c ? WorkspacePost::where('customer_id', $c->id)->findOrFail($post) : abort(404);
        $sw = $lang === 'sw';
        if ($p->status !== 'scheduled') {
            return back()->with('error', $sw ? 'Posti hii imeshatumwa; haiwezi kusitishwa.' : 'This post has already been sent and cannot be cancelled.');
        }
        $p->update(['status' => 'cancelled']);
        AuditLog::record('workspace.post_cancelled', 'customer '.$c->id, ['post' => $p->id]);

        return back()->with('status', $sw ? 'Posti imesitishwa.' : 'Post cancelled.');
    }

    /** A failed post is sent again with the same video and choices (the video is kept for a week). */
    public function retry(Request $request, string $lang, int $post)
    {
        $c = $this->customer();
        $p = $c ? WorkspacePost::where('customer_id', $c->id)->findOrFail($post) : abort(404);
        $sw = $lang === 'sw';
        if ($p->status !== 'failed' || ! $p->media_path || ! is_file((string) $p->mediaFile())) {
            return back()->with('error', $sw ? 'Posti hii haiwezi kujaribiwa tena. Tengeneza posti mpya.' : 'This post cannot be tried again. Create a new post.');
        }
        $p->update(['status' => 'scheduled', 'publish_at' => now(), 'attempts' => 0, 'error' => null, 'remote_id' => null, 'next_check_at' => null]);
        AuditLog::record('workspace.post_retried', 'customer '.$c->id, ['post' => $p->id]);

        return back()->with('status', $sw ? 'Inatumwa tena kwa TikTok sasa.' : 'Sending to TikTok again now.');
    }

    private function customer(): ?Customer
    {
        $c = Auth::guard('customer')->user();

        return $c instanceof Customer && ! $c->blocked ? $c : null;
    }

    private function base(string $lang): string
    {
        return $lang === 'sw' ? '/sw' : '';
    }

    private function page(string $lang, string $title, string $desc, string $body)
    {
        return SitePage::response($lang, 'account', $title, $desc, $body)->header('X-Robots-Tag', 'noindex');
    }
}
