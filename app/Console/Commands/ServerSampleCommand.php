<?php

namespace App\Console\Commands;

use App\Models\ServerSample;
use App\Support\ServerStatus;
use Carbon\Carbon;
use Illuminate\Console\Command;

/** Every 5 minutes: store the latest server snapshot as one history row; keep 30 days. */
class ServerSampleCommand extends Command
{
    protected $signature = 'hub:server-sample';

    protected $description = 'Record the server snapshot for trends on /admin/server';

    public function handle(): int
    {
        $s = ServerStatus::read();
        if (! $s) {
            return self::SUCCESS;
        }
        $disk = ServerStatus::rootDisk($s) ?? ['used' => 0, 'size' => 0];
        $swap = $s['memory']['swap_total'] ?? 0;

        ServerSample::firstOrCreate(['taken_at' => Carbon::createFromTimestamp($s['generated_at'])], [
            'cpu_pct' => $s['cpu']['pct'] ?? 0,
            'load1' => $s['cpu']['load1'] ?? 0,
            'mem_pct' => ServerStatus::memPct($s),
            'swap_pct' => $swap > 0 ? round(100 * $s['memory']['swap_used'] / $swap, 1) : 0,
            'disk_used' => $disk['used'],
            'disk_size' => $disk['size'],
            'net_rx' => $s['net']['rx'] ?? 0,
            'net_tx' => $s['net']['tx'] ?? 0,
            'problems' => count($s['problems'] ?? []),
        ]);
        ServerSample::where('taken_at', '<', now()->subDays(30))->delete();

        return self::SUCCESS;
    }
}
