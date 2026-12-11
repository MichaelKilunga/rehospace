@extends('admin.layout')
@section('title', 'Server')
@section('content')
@php
    use App\Support\ServerStatus as SS;
    $b = fn ($v) => SS::bytes($v === null ? null : (float) $v);
    $ago = fn (?int $ts) => $ts ? \Carbon\Carbon::createFromTimestamp($ts)->diffForHumans() : 'never';
    $tz = 'Africa/Dar_es_Salaam';
@endphp
<div class="a-head">
    <h1>Server</h1>
    @if ($s)<small class="muted">{{ $s['host'] }} · updated {{ $ago($s['generated_at']) }} · up {{ SS::duration($s['uptime']) }}</small>@endif
</div>

@if ($issues)
    <section class="a-card">
        <h2>Needs attention</h2>
        @foreach ($issues as [$level, $text])
            <div class="a-check {{ $level }}"><i class="fas {{ $level === 'bad' ? 'fa-circle-exclamation' : 'fa-triangle-exclamation' }}"></i><span>{{ $text }}</span></div>
        @endforeach
    </section>
@else
    <div class="a-alert ok"><i class="fas fa-circle-check"></i> All checks are fine.</div>
@endif

@if ($s)
    @php
        $cpuLoadPct = min(100, round(100 * $s['cpu']['load5'] / max(1, $s['cpu']['count'])));
        $swapPct = $s['memory']['swap_total'] ? round(100 * $s['memory']['swap_used'] / $s['memory']['swap_total']) : 0;
        $meters = [
            ['CPU', $s['cpu']['pct'], SS::level($s['cpu']['pct'], 70, 90), $s['cpu']['count'].' CPUs · load '.$s['cpu']['load1'].' / '.$s['cpu']['load5'].' / '.$s['cpu']['load15']],
            ['Memory', $mem, SS::level($mem, 80, 90), $b($s['memory']['total'] - $s['memory']['available']).' of '.$b($s['memory']['total']).' · '.$b($s['memory']['available']).' free'],
            ['Disk /', $disk['pct'] ?? 0, SS::level($disk['pct'] ?? 0, 75, 85), $disk ? $b($disk['used']).' of '.$b($disk['size']).' · '.$b($disk['avail']).' free' : '—'],
            ['Swap', $swapPct, SS::level($swapPct, 25, 50), $b($s['memory']['swap_used']).' of '.$b($s['memory']['swap_total'])],
        ];
    @endphp
    <div class="a-meters">
        @foreach ($meters as [$label, $pct, $lvl, $sub])
            <div class="a-meter {{ $lvl }}">
                <div class="a-meter-top"><span>{{ $label }}</span><strong>{{ round($pct) }}%</strong></div>
                <div class="a-meter-track" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($pct) }}" aria-label="{{ $label }}"><span style="width: {{ max(1, min(100, $pct)) }}%"></span></div>
                <small class="muted">{{ $sub }}</small>
            </div>
        @endforeach
    </div>

    <section class="a-card">
        <h2>Disk forecast</h2>
        @if ($forecast && $forecast['per_day'] > 0)
            <p>The disk grows about <strong>{{ $b($forecast['per_day']) }} a day</strong> (last 7 days).
                At this rate it reaches the 85% alert level in <strong>{{ $forecast['to_alert'] < 1 ? 'less than a day' : number_format($forecast['to_alert']).' days' }}</strong>
                and is full in <strong>{{ number_format($forecast['to_full']) }} days</strong>.</p>
        @elseif ($forecast)
            <p>The disk is not growing over the last 7 days.</p>
        @else
            <p class="muted">Needs a few hours of history first (a sample is saved every 5 minutes).</p>
        @endif
        @if ($traffic)<p class="muted small">Network, last 24 h: {{ $b($traffic['in']) }} in · {{ $b($traffic['out']) }} out.</p>@endif
    </section>
@endif

<section class="a-card">
    <div class="a-head"><h2>Trends</h2>
        <nav class="a-pills">@foreach (array_keys(\App\Http\Controllers\Admin\ServerController::RANGES) as $r)<a href="/admin/server?range={{ $r }}" @class(['on' => $r === $range])>{{ $r }}</a>@endforeach</nav>
    </div>
    @foreach ($charts as $title => $pts)
        <figure class="a-chart">
            <figcaption>{{ $title }} @if ($pts->isNotEmpty())<strong>{{ $pts->last()['v'] }}%</strong>@endif</figcaption>
            @if ($pts->count() < 2)
                <p class="muted small">Not enough history yet.</p>
            @else
                @php
                    $W = 600; $H = 120; $L = 30; $T = 6; $pw = $W - $L - 6; $ph = $H - $T - 18;
                    $n = $pts->count();
                    $xy = $pts->values()->map(fn ($p, $i) => [round($L + $pw * $i / ($n - 1), 1), round($T + $ph * (1 - min(100, max(0, $p['v'])) / 100), 1)]);
                    $line = $xy->map(fn ($p) => $p[0].','.$p[1])->implode(' ');
                    $area = $L.','.($T + $ph).' '.$line.' '.($L + $pw).','.($T + $ph);
                    $last = $xy->last();
                @endphp
                <svg viewBox="0 0 {{ $W }} {{ $H }}" class="a-svg" role="img" aria-label="{{ $title }}, {{ $range }}" data-points='@json($pts)' data-l="{{ $L }}" data-pw="{{ $pw }}" data-t="{{ $T }}" data-ph="{{ $ph }}">
                    @foreach ([0, 50, 100] as $g)
                        <line x1="{{ $L }}" x2="{{ $L + $pw }}" y1="{{ $T + $ph * (1 - $g / 100) }}" y2="{{ $T + $ph * (1 - $g / 100) }}" class="a-grid"/>
                        <text x="{{ $L - 4 }}" y="{{ $T + $ph * (1 - $g / 100) + 4 }}" class="a-axis" text-anchor="end">{{ $g }}</text>
                    @endforeach
                    <text x="{{ $L }}" y="{{ $H - 3 }}" class="a-axis">{{ $pts->first()['t'] }}</text>
                    <text x="{{ $L + $pw }}" y="{{ $H - 3 }}" class="a-axis" text-anchor="end">{{ $pts->last()['t'] }}</text>
                    <polygon points="{{ $area }}" class="a-area"/>
                    <polyline points="{{ $line }}" class="a-line"/>
                    <circle cx="{{ $last[0] }}" cy="{{ $last[1] }}" r="4" class="a-pt"/>
                    <line class="a-cross" y1="{{ $T }}" y2="{{ $T + $ph }}" x1="-10" x2="-10"/>
                </svg>
                <div class="a-tip" hidden></div>
            @endif
        </figure>
    @endforeach
</section>

@if ($s)
    <section class="a-card">
        <h2>Websites</h2>
        @foreach ($s['sites'] as $site)
            @php $ok = $site['code'] >= 200 && $site['code'] < 400; @endphp
            <div class="a-row">
                <span><i class="fas {{ $ok ? 'fa-circle-check ok' : 'fa-circle-xmark bad' }}"></i> {{ $site['name'] }}</span>
                <small class="{{ $ok ? 'muted' : 'bad' }} a-nowrap">HTTP {{ $site['code'] ?: 'no answer' }}{{ $site['ms'] !== null ? ' · '.$site['ms'].' ms' : '' }}{{ isset($site['https']) && ! $site['https'] && $ok ? ' · no HTTPS' : '' }}</small>
            </div>
        @endforeach
    </section>

    <section class="a-card">
        <h2>Services and workers</h2>
        <div class="a-chips">
            @foreach ($s['services'] as $svc)<span class="a-chip {{ $svc['active'] ? 'ok' : 'bad' }}">{{ $svc['name'] }}</span>@endforeach
        </div>
        <div class="a-chips mt">
            @foreach ($s['workers'] as $w)<span class="a-chip {{ in_array($w['state'], ['RUNNING', 'STARTING'], true) ? 'ok' : 'bad' }}" title="{{ $w['info'] }}">{{ explode(':', $w['name'])[0] }}{{ $w['state'] !== 'RUNNING' ? ' · '.$w['state'] : '' }}</span>@endforeach
        </div>
        <p class="muted small mt">MySQL: {{ $s['mysql']['connections'] }} connections now (peak {{ $s['mysql']['max_used'] }} of {{ $s['mysql']['max_connections'] }}) · up {{ SS::duration($s['mysql']['uptime']) }} · {{ number_format($s['mysql']['slow_queries']) }} slow queries since start.</p>
    </section>

    <section class="a-card">
        <h2>Backups</h2>
        @php $bk = $s['backups']; @endphp
        <div class="a-row"><span>Database change log (every 5 min)</span><small class="a-nowrap">{{ $ago($bk['binlog_ok_at']) }}</small></div>
        <div class="a-row"><span>Full database copy (02:00 and 14:00)</span><small class="a-nowrap">{{ $bk['db'] ? $ago($bk['db']['at']).' · '.$b($bk['db']['size']) : 'none' }}</small></div>
        <div class="a-row"><span>Files and settings (03:15)</span><small class="a-nowrap">{{ $bk['files'] ? $ago($bk['files']['at']).' · '.$b($bk['files']['size']) : 'none' }}</small></div>
        <div class="a-row"><span>Monthly restore test</span><small>{{ $bk['restore_test'] ?: 'no result yet' }}</small></div>
        <div class="a-row"><span>SMS health check (every 5 min)</span><small class="a-nowrap">{{ $ago($bk['health_ran_at']) }}</small></div>
    </section>

    <section class="a-card">
        <h2>Certificates</h2>
        @foreach (array_slice($s['certs'], 0, 6) as $c)
            <div class="a-row"><span>{{ $c['name'] }}</span><small class="{{ $c['days'] < 14 ? 'bad' : ($c['days'] < 21 ? 'warn-t' : 'muted') }} a-nowrap">{{ $c['days'] }} days left</small></div>
        @endforeach
        @if (count($s['certs']) > 6)
            <details class="a-more"><summary class="small">All {{ count($s['certs']) }}</summary>
                @foreach (array_slice($s['certs'], 6) as $c)<div class="a-row"><span>{{ $c['name'] }}</span><small class="muted">{{ $c['days'] }} days</small></div>@endforeach
            </details>
        @endif
    </section>

    @php $maxDb = max(1, collect($s['databases'])->max('size')); @endphp
    <section class="a-card">
        <h2>Databases</h2>
        <div class="a-bars">
            @foreach ($s['databases'] as $db)
                <div class="a-bar"><span class="a-bar-label">{{ $db['name'] }}</span><span class="a-bar-track"><span style="width: {{ max(1, round(100 * $db['size'] / $maxDb)) }}%"></span></span><strong>{{ $b($db['size']) }}</strong></div>
            @endforeach
        </div>
        @php $queues = collect($s['databases'])->filter(fn ($d) => ($d['jobs'] ?? 0) > 0 || ($d['failed'] ?? 0) > 0); @endphp
        @if ($queues->isNotEmpty())
            <p class="small mt"><strong>Background jobs:</strong>
                @foreach ($queues as $q){{ $q['name'] }} {{ number_format($q['jobs']) }} waiting, <span class="{{ $q['failed'] >= 100 ? 'bad' : '' }}">{{ number_format($q['failed']) }} failed</span>@if (! $loop->last) · @endif @endforeach
            </p>
        @endif
    </section>

    @php $rows = $s['folders']['rows'] ?? []; $maxF = max(1, collect($rows)->max('size')); @endphp
    <section class="a-card">
        <h2>Biggest folders <small class="muted">(measured {{ $ago($s['folders']['at'] ?? null) }})</small></h2>
        <div class="a-bars">
            @foreach (array_slice($rows, 0, 12) as $f)
                <div class="a-bar"><span class="a-bar-label">{{ $f['path'] }}</span><span class="a-bar-track"><span style="width: {{ max(1, round(100 * $f['size'] / $maxF)) }}%"></span></span><strong>{{ $b($f['size']) }}</strong></div>
            @endforeach
        </div>
    </section>

    <section class="a-card">
        <h2>Top processes by memory</h2>
        @foreach ($s['processes'] as $p)
            <div class="a-row"><span>{{ $p['cmd'] }} <small class="muted">{{ $p['user'] }} · pid {{ $p['pid'] }}</small></span><small class="a-nowrap">{{ $b($p['rss']) }} · CPU {{ $p['cpu'] }}%</small></div>
        @endforeach
    </section>

    <section class="a-card">
        <h2>Security and updates</h2>
        @php $sec = $s['security']; @endphp
        <div class="a-row"><span>Failed SSH logins, last 24 h</span><strong>{{ number_format($sec['ssh_failed_24h']) }}</strong></div>
        <div class="a-row"><span>Addresses blocked now (fail2ban)</span><strong>{{ $sec['banned_now'] ?? '—' }}</strong></div>
        <div class="a-row"><span>System updates waiting</span><strong>{{ $sec['updates'] }}{{ $sec['security_updates'] ? ' ('.$sec['security_updates'].' security)' : '' }}</strong></div>
        <div class="a-row"><span>Restart needed</span><strong class="{{ $sec['reboot_required'] ? 'warn-t' : 'ok' }}">{{ $sec['reboot_required'] ? 'Yes' : 'No' }}</strong></div>
        <p class="muted small mt">Kernel {{ $s['kernel'] }} · snapshot took {{ number_format($s['took_ms'] / 1000, 1) }} s.</p>
    </section>
@endif
@endsection

@push('scripts')
<script>
// Crosshair + value on hover/touch for each trend chart.
document.querySelectorAll('.a-svg').forEach(svg => {
    const pts = JSON.parse(svg.dataset.points), L = +svg.dataset.l, PW = +svg.dataset.pw, T = +svg.dataset.t, PH = +svg.dataset.ph;
    const tip = svg.nextElementSibling, cross = svg.querySelector('.a-cross');
    const move = e => {
        const r = svg.getBoundingClientRect(), x = ((e.touches ? e.touches[0].clientX : e.clientX) - r.left) * 600 / r.width;
        const i = Math.max(0, Math.min(pts.length - 1, Math.round((x - L) / PW * (pts.length - 1))));
        const cx = L + PW * i / (pts.length - 1);
        cross.setAttribute('x1', cx); cross.setAttribute('x2', cx);
        tip.hidden = false; tip.textContent = pts[i].t + ' · ' + pts[i].v + '%';
        tip.style.left = Math.min(r.width - 140, Math.max(0, cx * r.width / 600 - 70)) + 'px';
    };
    const hide = () => { tip.hidden = true; cross.setAttribute('x1', -10); cross.setAttribute('x2', -10); };
    svg.addEventListener('mousemove', move); svg.addEventListener('touchstart', move, {passive: true}); svg.addEventListener('touchmove', move, {passive: true});
    svg.addEventListener('mouseleave', hide);
});
</script>
@endpush
