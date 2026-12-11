<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServerSample;
use App\Support\ServerStatus;
use Illuminate\Http\Request;

/** Server health for the system admin: resources now, trends, forecast, sites, workers, backups, security. */
class ServerController extends Controller
{
    /** Range => [hours, bucket minutes]. */
    public const RANGES = ['24h' => [24, 5], '7d' => [168, 60], '30d' => [720, 360]];

    public function index(Request $request)
    {
        $range = array_key_exists((string) $request->query('range'), self::RANGES) ? $request->query('range') : '7d';
        [$hours, $bucket] = self::RANGES[$range];
        $s = ServerStatus::read();

        $samples = ServerSample::where('taken_at', '>=', now()->subHours($hours))->orderBy('taken_at')->get();
        $grouped = $samples->groupBy(fn ($x) => intdiv($x->taken_at->getTimestamp(), $bucket * 60));
        $series = fn (callable $f) => $grouped->map(fn ($g) => [
            't' => $g->first()->taken_at->timezone(PostsController::TZ)->format($hours > 24 ? 'D d M H:i' : 'H:i'),
            'v' => round($g->avg($f), 1),
        ])->values();

        $charts = [
            'CPU used (%)' => $series(fn ($x) => (float) $x->cpu_pct),
            'Memory used (%)' => $series(fn ($x) => (float) $x->mem_pct),
            'Disk / used (%)' => $series(fn ($x) => $x->disk_size ? round(100 * $x->disk_used / $x->disk_size, 1) : 0),
        ];

        // Traffic over the last 24 h from the interface counters (a reboot resets them: skip negative steps).
        $day = ServerSample::where('taken_at', '>=', now()->subDay())->orderBy('taken_at')->get(['net_rx', 'net_tx']);
        $rx = $tx = 0;
        foreach ($day->values() as $i => $x) {
            if ($i > 0) {
                $prev = $day[$i - 1];
                $rx += max(0, $x->net_rx - $prev->net_rx);
                $tx += max(0, $x->net_tx - $prev->net_tx);
            }
        }

        return view('admin.server', [
            's' => $s,
            'issues' => ServerStatus::issues($s),
            'disk' => $s ? ServerStatus::rootDisk($s) : null,
            'mem' => $s ? ServerStatus::memPct($s) : null,
            'forecast' => ServerStatus::diskForecast(ServerSample::where('taken_at', '>=', now()->subDays(7))->orderBy('taken_at')->get()),
            'charts' => $charts,
            'range' => $range,
            'traffic' => $day->count() > 1 ? ['in' => $rx, 'out' => $tx] : null,
        ]);
    }
}
