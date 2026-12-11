<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Download;
use App\Models\InstallEvent;
use App\Models\Lead;
use App\Models\Click;
use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Setting;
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
    ];

    public function index()
    {
        $since = now()->subDays(7);
        $accounts = PlatformAccount::all()->keyBy('platform');
        $tz = PostsController::TZ;

        // Things that need the owner, worst first. Each links to where it is fixed.
        $checks = [];
        $next = Post::where('type', 'social')->where('status', 'scheduled')->where('publish_at', '>', now())->orderBy('publish_at')->first();
        if ($next && ! Setting::enabled('poster')) {
            $checks[] = ['bad', 'Auto-poster imezimwa: '.$next->code.' haitatoka '.$next->publish_at->timezone($tz)->format('D d M H:i').'.', '/admin#swichi'];
        }
        if ($next && ! Setting::enabled('blog')) {
            $checks[] = ['bad', 'Blog imezimwa: viungo /p/ kwenye Instagram na TikTok vitaonyesha "haipo".', '/admin#swichi'];
        }
        if ($next && ! Setting::enabled('tracking')) {
            $checks[] = ['warn', 'Click tracking imezimwa: hutaona mibofyo ya kila chapisho.', '/admin#swichi'];
        }
        if ($n = PostTarget::whereIn('status', ['failed', 'held'])->count()) {
            $checks[] = ['bad', "Machapisho $n yameshindikana au yamezuiwa.", '/admin/posts?when=all&status=problem'];
        }
        if ($n = PostTarget::where('status', 'manual')->count()) {
            $checks[] = ['warn', "Machapisho $n yanasubiri uyaposti kwa mkono.", '/admin/today'];
        }
        foreach ($accounts as $acc) {
            if ($acc->token_expires_at && $acc->token_expires_at->lt(now()->addDays(7))) {
                $checks[] = [$acc->token_expires_at->isPast() ? 'bad' : 'warn',
                    ucfirst($acc->platform).': muunganiko unaisha '.$acc->token_expires_at->diffForHumans().'. Unganisha upya.', '/admin#mitandao'];
            }
        }
        if ($n = Post::where('type', 'social')->where('status', 'draft')->where('publish_at', '>', now())->count()) {
            $checks[] = ['warn', "Machapisho $n yamesimamishwa na hayatatoka.", '/admin/posts?status=draft'];
        }

        $dayStart = now()->timezone($tz)->startOfDay()->utc();

        return view('admin.dashboard', [
            'checks' => $checks,
            'upcoming' => Post::where('type', 'social')->whereIn('status', ['scheduled', 'draft'])
                ->where('publish_at', '>', now())->orderBy('publish_at')->limit(3)->get(),
            'today' => [
                'Machapisho leo' => Post::where('type', 'social')->whereBetween('publish_at', [$dayStart, $dayStart->copy()->addDay()])->count(),
                'Mibofyo leo' => Click::where('created_at', '>=', $dayStart)->count(),
                'Yaliyobaki ratibani' => Post::where('type', 'social')->where('status', 'scheduled')->where('publish_at', '>', now())->count(),
                'Wateja hawajajibiwa' => Lead::where('status', 'new')->count(),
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
            'leads' => Lead::latest()->limit(10)->get(),
        ]);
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
