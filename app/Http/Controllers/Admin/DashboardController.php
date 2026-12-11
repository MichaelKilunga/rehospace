<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Download;
use App\Models\InstallEvent;
use App\Models\Lead;
use App\Models\PlatformAccount;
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

        return view('admin.dashboard', [
            'switches' => collect(Setting::SWITCHES)->map(fn ($label, $key) => ['label' => $label, 'on' => Setting::enabled($key)]),
            'accounts' => PlatformAccount::all()->keyBy('platform'),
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
