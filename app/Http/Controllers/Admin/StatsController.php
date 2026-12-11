<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Click;
use App\Models\Download;
use App\Models\InstallEvent;
use App\Models\Lead;
use App\Models\Post;
use Illuminate\Http\Request;

/** What the posts bring: clicks -> downloads -> installs -> licences, by platform, product and time of day. */
class StatsController extends Controller
{
    public const PERIODS = [7 => 'Siku 7', 30 => 'Siku 30', 90 => 'Siku 90'];

    public function index(Request $request)
    {
        $days = array_key_exists((int) $request->query('days'), self::PERIODS) ? (int) $request->query('days') : 30;
        $since = now()->subDays($days);

        $clicks = Click::where('created_at', '>=', $since)->get(['code', 'platform']);
        $posts = Post::whereIn('code', $clicks->pluck('code')->unique())->get(['code', 'title', 'product', 'publish_at'])->keyBy('code');

        $byProduct = $clicks->groupBy(fn ($c) => Post::PRODUCTS[$posts[$c->code]->product ?? ''] ?? 'Nyingine')->map->count()->sortDesc();
        $bySlot = $clicks->groupBy(fn ($c) => PostsController::SLOTS[PostsController::slotOf($posts[$c->code]->publish_at ?? null)] ?? 'Nyingine')
            ->map->count()->sortDesc();
        $top = $clicks->countBy('code')->sortDesc()->take(10)
            ->map(fn ($n, $code) => ['n' => $n, 'post' => $posts[$code] ?? null]);

        $bought = InstallEvent::where('event', 'licence_bought')->where('happened_at', '>=', $since);

        return view('admin.stats', [
            'days' => $days, 'periods' => self::PERIODS,
            'funnel' => [
                'Mibofyo' => $clicks->count(),
                'Wamepakua' => Download::where('created_at', '>=', $since)->count(),
                'Wamesakinisha' => InstallEvent::where('event', 'install_registered')->where('happened_at', '>=', $since)->count(),
                'Wamenunua leseni' => (clone $bought)->count(),
            ],
            'revenue' => (int) (clone $bought)->sum('amount_tzs'),
            'leads' => Lead::where('created_at', '>=', $since)->count(),
            'byPlatform' => $clicks->countBy(fn ($c) => $c->platform ? ucfirst($c->platform) : 'Bila jukwaa')->sortDesc(),
            'byProduct' => $byProduct,
            'bySlot' => $bySlot,
            'top' => $top,
            'downloadsByProduct' => Download::where('created_at', '>=', $since)->selectRaw('product, count(*) as n')->groupBy('product')->pluck('n', 'product'),
            'recentInstalls' => InstallEvent::latest('happened_at')->limit(15)->get(),
        ]);
    }
}
