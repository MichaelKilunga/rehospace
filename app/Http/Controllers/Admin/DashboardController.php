<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Download;
use App\Models\InstallEvent;
use App\Models\Lead;
use App\Models\Click;
use App\Models\CustomerProduct;
use App\Models\Earning;
use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Setting;
use App\Support\ServerStatus;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Platforms in the order the owner connects them. */
    public const PLATFORMS = [
        'tiktok' => ['TikTok', 'fab fa-tiktok'],
        'meta' => ['Facebook + Instagram', 'fab fa-facebook'],
        'threads' => ['Threads', 'fab fa-threads'],
        'linkedin' => ['LinkedIn', 'fab fa-linkedin'],
        'pinterest' => ['Pinterest', 'fab fa-pinterest'],
        'google' => ['Google Business Profile', 'fab fa-google'],
    ];

    public function index()
    {
        if (! \App\Support\Access::isOwner()) {
            return redirect(\App\Support\Access::home());
        }
        $since = now()->subDays(7);
        $accounts = PlatformAccount::all()->keyBy('platform');
        $tz = PostsController::TZ;

        // Things that need the owner, worst first. Each links to where it is fixed.
        $checks = [];
        $next = Post::where('type', 'social')->where('status', 'scheduled')->where('publish_at', '>', now())->orderBy('publish_at')->first();
        if ($next && ! Setting::enabled('poster')) {
            $checks[] = ['bad', 'The Auto-poster is off: '.$next->code.' will not go out on '.$next->publish_at->timezone($tz)->format('D d M H:i').'.', '/admin#switches'];
        }
        if ($next && ! Setting::enabled('blog')) {
            $checks[] = ['bad', 'Blog is off: the /p/ links in Instagram and TikTok captions will show "not found".', '/admin#switches'];
        }
        if ($next && ! Setting::enabled('tracking')) {
            $checks[] = ['warn', 'Click tracking is off: you will not see clicks per post.', '/admin#switches'];
        }
        if ($n = PostTarget::whereIn('status', ['failed', 'held'])->count()) {
            $checks[] = ['bad', "$n post(s) failed or are held.", '/admin/posts?when=all&status=problem'];
        }
        if ($n = PostTarget::where('status', 'manual')->count()) {
            $checks[] = ['warn', "$n post(s) are waiting for you to post them by hand.", '/admin/today'];
        }
        foreach ($accounts as $acc) {
            if (($acc->extra['health']['ok'] ?? null) === false) {
                $checks[] = ['bad', ucfirst($acc->platform).': the connection is not working. Press Reconnect.', '/admin#accounts'];
            }
            // Pinterest and TikTok renew by themselves with their refresh token; LinkedIn cannot.
            if ($acc->token_expires_at && ! ($acc->refresh_token && in_array($acc->platform, ['pinterest', 'tiktok', 'google'], true)) && $acc->token_expires_at->lt(now()->addDays(7))) {
                $checks[] = [$acc->token_expires_at->isPast() ? 'bad' : 'warn',
                    ucfirst($acc->platform).': the connection expires '.$acc->token_expires_at->diffForHumans().'. Connect again.', '/admin#accounts'];
            }
        }
        if ($n = Post::where('type', 'social')->where('status', 'draft')->where('publish_at', '>', now())->count()) {
            $checks[] = ['warn', "$n post(s) are paused and will not go out.", '/admin/posts?status=draft'];
        }
        $server = collect(ServerStatus::issues(ServerStatus::read()));
        if ($server->isNotEmpty()) {
            $bad = $server->where(0, 'bad')->count();
            $checks[] = [$bad ? 'bad' : 'warn', 'Server: '.$server->first()[1].($server->count() > 1 ? ' (+'.($server->count() - 1).' more)' : ''), '/admin/server'];
        }

        $dayStart = now()->timezone($tz)->startOfDay()->utc();

        // Money in, read from the same tables as the Money page.
        $local = now()->timezone($tz);
        $monthStart = $local->copy()->startOfMonth();
        $lastMonth = $monthStart->copy()->subMonth();
        $money = MoneyController::payments($lastMonth->copy()->utc());
        $sum = fn ($from, $to = null) => (int) $money->filter(fn ($p) => $p['at']->gte($from) && (! $to || $p['at']->lt($to)))->sum('amount');
        $ends = CustomerProduct::with('customer')->whereIn('status', ['active', 'trial'])->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now(), now()->addDays(CustomerProduct::SOON_DAYS)])->orderBy('expires_at');

        return view('admin.dashboard', [
            'checks' => $checks,
            'upcoming' => Post::where('type', 'social')->whereIn('status', ['scheduled', 'draft'])
                ->where('publish_at', '>', now())->orderBy('publish_at')->limit(3)->get(),
            'today' => [
                'Posts today' => Post::where('type', 'social')->whereBetween('publish_at', [$dayStart, $dayStart->copy()->addDay()])->count(),
                'Clicks today' => Click::where('created_at', '>=', $dayStart)->count(),
                'Still scheduled' => Post::where('type', 'social')->where('status', 'scheduled')->where('publish_at', '>', now())->count(),
                'Leads not answered' => Lead::where('status', 'new')->count(),
            ],
            'switches' => collect(Setting::SWITCHES)->map(fn ($label, $key) => ['label' => $label, 'on' => Setting::enabled($key)]),
            'accounts' => $accounts,
            'platforms' => self::PLATFORMS,
            'stats' => [
                'Leads (7 days)' => Lead::where('created_at', '>=', $since)->count(),
                'Downloads (7 days)' => Download::where('created_at', '>=', $since)->count(),
                'Installs (7 days)' => InstallEvent::where('event', 'install_registered')->where('created_at', '>=', $since)->count(),
                'Licences bought (7 days)' => InstallEvent::where('event', 'licence_bought')->where('created_at', '>=', $since)->count(),
            ],
            'money' => [
                'week' => $sum($local->copy()->startOfWeek(\Carbon\Carbon::MONDAY)->utc()),
                'month' => $sum($monthStart->copy()->utc()),
                'last' => $sum($lastMonth->copy()->utc(), $monthStart->copy()->utc()),
                'monthName' => $monthStart->format('F'),
            ],
            'ending' => (clone $ends)->limit(6)->get(),
            'endingCount' => $ends->count(),
            'owed' => (int) Earning::where('status', 'owed')->sum('amount_tzs'),
            'calls' => Lead::toCall()->limit(5)->get(),
            'waiting' => Lead::toCall()->count(),
        ]);
    }

    /** "Check" beside an account: does the connection really work? */
    public function check(\App\Services\AccountHealth $health, string $platform)
    {
        $accounts = PlatformAccount::whereIn('platform', $platform === 'meta' ? ['facebook', 'instagram'] : [$platform])->get();
        abort_if($accounts->isEmpty(), 422);
        $name = self::PLATFORMS[$platform][0];
        foreach ($accounts as $acc) {
            $r = $health->check($acc);
            if (! $r['ok']) {
                return back()->with('error', $name.': '.$r['error'].($r['ok'] === false ? ' Press Reconnect.' : ' Try again in a minute.'));
            }
        }

        return back()->with('status', $name.': the connection works.');
    }

    public function toggle(Request $request, string $key)
    {
        abort_unless(array_key_exists($key, Setting::SWITCHES), 404);
        $on = ! Setting::enabled($key);
        Setting::put('switch.'.$key, $on ? '1' : '0');
        AuditLog::record('switch.'.$key, $on ? 'on' : 'off');

        return redirect('/admin')->with('status', Setting::SWITCHES[$key].': '.($on ? 'ON' : 'OFF'));
    }
}
