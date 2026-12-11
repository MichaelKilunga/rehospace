<?php

namespace App\Support;

use App\Models\ServerSample;
use Illuminate\Support\Collection;

/**
 * Reads the server snapshot written by /usr/local/sbin/rehospace-status (root, every 5 min)
 * and turns it into warnings with the same limits as the SMS health check (rehospace-health).
 */
class ServerStatus
{
    public const STALE_SECONDS = 900;

    public static function read(): ?array
    {
        $path = (string) config('hub.server_status');
        if ($path === '' || ! is_readable($path)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($path), true);

        return is_array($data) && isset($data['generated_at']) ? $data : null;
    }

    public static function rootDisk(array $s): ?array
    {
        return collect($s['disks'] ?? [])->firstWhere('mount', '/') ?? ($s['disks'][0] ?? null);
    }

    public static function memPct(array $s): float
    {
        $m = $s['memory'] ?? [];

        return ($m['total'] ?? 0) > 0 ? round(100 * (1 - $m['available'] / $m['total']), 1) : 0.0;
    }

    /** ok | warn | bad for a percentage, given the warn and bad limits. */
    public static function level(float $value, float $warn, float $bad): string
    {
        return $value >= $bad ? 'bad' : ($value >= $warn ? 'warn' : 'ok');
    }

    /**
     * Everything worth the owner's attention, worst first: [level, message].
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function issues(?array $s): array
    {
        if (! $s) {
            return [['bad', 'No server data. The collector (/usr/local/sbin/rehospace-status) has not run or the hub cannot read its file.']];
        }
        $out = [];
        $age = time() - (int) $s['generated_at'];
        if ($age > self::STALE_SECONDS) {
            $out[] = ['bad', 'Server data is '.intdiv($age, 60).' min old: the 5-minute collector has stopped.'];
        }
        foreach ($s['problems'] ?? [] as $p) {
            $out[] = ['bad', ucfirst($p).'.'];
        }
        foreach ($s['disks'] ?? [] as $d) {
            if ($d['pct'] >= 75 && $d['pct'] < 85) {
                $out[] = ['warn', "Disk {$d['mount']} is {$d['pct']}% full."];
            }
            if (($d['inode_pct'] ?? 0) >= 80) {
                $out[] = [$d['inode_pct'] >= 90 ? 'bad' : 'warn', "Disk {$d['mount']} uses {$d['inode_pct']}% of its file slots (inodes)."];
            }
        }
        $mem = self::memPct($s);
        if ($mem >= 80) {
            $out[] = [$mem >= 90 ? 'bad' : 'warn', "Memory is {$mem}% used."];
        }
        $swap = $s['memory']['swap_total'] ?? 0;
        if ($swap > 0 && ($s['memory']['swap_used'] / $swap) >= 0.5) {
            $out[] = ['warn', 'Swap is '.round(100 * $s['memory']['swap_used'] / $swap).'% used: the server is short of memory.'];
        }
        $cpus = max(1, (int) ($s['cpu']['count'] ?? 1));
        if (($s['cpu']['load15'] ?? 0) > $cpus) {
            $out[] = ['warn', "15-minute load {$s['cpu']['load15']} is above the {$cpus} CPUs."];
        }
        foreach ($s['sites'] ?? [] as $site) {
            if ($site['code'] === 0 || $site['code'] >= 500) {
                $out[] = ['bad', "{$site['name']} does not answer properly (HTTP {$site['code']})."];
            }
        }
        foreach ($s['workers'] ?? [] as $w) {
            if (! in_array($w['state'], ['RUNNING', 'STARTING'], true)) {
                $out[] = ['bad', "Worker {$w['name']} is {$w['state']}."];
            }
        }
        foreach ($s['certs'] ?? [] as $c) {
            if ($c['days'] < 21) {
                $out[] = [$c['days'] < 14 ? 'bad' : 'warn', "Certificate {$c['name']} expires in {$c['days']} days."];
            }
        }
        foreach ($s['databases'] ?? [] as $db) {
            if (($db['failed'] ?? 0) >= 100) {
                $out[] = ['warn', "{$db['name']} has ".number_format($db['failed']).' failed background jobs.'];
            }
        }
        $sec = $s['security'] ?? [];
        if (! empty($sec['reboot_required'])) {
            $out[] = ['warn', 'A restart is needed to finish system updates (plan it at night, after checking active users).'];
        }
        if (($sec['security_updates'] ?? 0) > 0) {
            $out[] = ['warn', $sec['security_updates'].' security update(s) waiting.'];
        }
        usort($out, fn ($a, $b) => ($a[0] === 'bad' ? 0 : 1) <=> ($b[0] === 'bad' ? 0 : 1));

        return $out;
    }

    /**
     * Days until the root disk reaches 85% (alert level) and 100%, from the growth over the samples
     * (least-squares line). Null when the disk is not growing or there is too little history.
     *
     * @param  Collection<int, ServerSample>  $samples
     * @return array{per_day: int, to_alert: ?float, to_full: ?float}|null
     */
    public static function diskForecast(Collection $samples): ?array
    {
        $pts = $samples->filter(fn ($s) => $s->disk_size > 0)->values();
        if ($pts->count() < 12 || $pts->last()->taken_at->diffInHours($pts->first()->taken_at, true) < 6) {
            return null;
        }
        $t0 = $pts->first()->taken_at->getTimestamp();
        $xs = $pts->map(fn ($s) => ($s->taken_at->getTimestamp() - $t0) / 86400);
        $ys = $pts->pluck('disk_used')->map(fn ($v) => (float) $v);
        $n = $pts->count();
        $mx = $xs->avg();
        $my = $ys->avg();
        $num = $den = 0.0;
        foreach ($xs as $i => $x) {
            $num += ($x - $mx) * ($ys[$i] - $my);
            $den += ($x - $mx) ** 2;
        }
        $slope = $den > 0 ? $num / $den : 0.0; // bytes per day
        $last = $pts->last();
        $days = fn (float $limit) => $slope > 0 ? max(0, ($limit - $last->disk_used) / $slope) : null;

        return [
            'per_day' => (int) round($slope),
            'to_alert' => $days($last->disk_size * 0.85),
            'to_full' => $days((float) $last->disk_size),
        ];
    }

    public static function bytes(?float $b): string
    {
        if ($b === null) {
            return '—';
        }
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while (abs($b) >= 1024 && $i < 4) {
            $b /= 1024;
            $i++;
        }

        return ($i >= 3 ? number_format($b, 1) : number_format($b)).' '.$u[$i];
    }

    public static function duration(int $seconds): string
    {
        $d = intdiv($seconds, 86400);
        $h = intdiv($seconds % 86400, 3600);
        $m = intdiv($seconds % 3600, 60);

        return $d ? "{$d}d {$h}h" : ($h ? "{$h}h {$m}m" : "{$m}m");
    }
}
