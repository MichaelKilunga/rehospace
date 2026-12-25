@extends('admin.layout')
@section('title', 'Visitors')
@section('wide', '1')
@section('content')
@php
    use App\Services\Visitors;
    $link = fn (array $change) => '/admin/visitors?'.http_build_query(array_filter(array_merge(['days' => $days], $filters, $change)));
    $clock = fn ($s) => Visitors::clock($s);
    $pct = fn ($n, $of) => $of ? round($n / $of * 100).'%' : '0%';
    $change = function ($a, $b) {
        if ((float) $b == 0) return '';
        $d = round(($a - $b) / $b * 100);
        return $d == 0 ? 'same as before' : ($d > 0 ? '▲ '.$d.'% more' : '▼ '.abs($d).'% less');
    };
    $asked = $now->whatsapp + $now->called + $now->leads;
@endphp
<div class="a-head"><h1>Visitors</h1>
    <a class="a-btn sm ghost" href="/admin/visitors.csv?{{ http_build_query(['days' => $days] + $filters) }}"><i class="fas fa-file-csv"></i> Download CSV</a>
</div>

@if (! $on)
    <div class="a-alert warn">Counting is off, so no new visits are being recorded.
        @if (\App\Support\Access::isOwner())<form method="post" action="/admin/switch/visitors" style="display:inline">@csrf<button class="a-btn sm">Turn it on</button></form>@else Ask the owner to turn it on.@endif
    </div>
@endif

<nav class="a-pills" aria-label="Period">
    @foreach ($periods as $d => $label)<a href="{{ $link(['days' => $d]) }}" @class(['on' => $d === $days])>{{ $label }}</a>@endforeach
</nav>
<nav class="a-tabs v-who" aria-label="Who">
    @foreach ($who as $k => $label)<a href="{{ $link(['who' => $k]) }}" @class(['on' => $filters['who'] === $k])>{{ $label }}<small>{{ number_format($split[$k]) }} {{ $split[$k] === 1 ? 'visit' : 'visits' }}</small></a>@endforeach
    <a href="#robots">Robots<small>{{ number_format($robotTotal) }} pages opened</small></a>
</nav>
<p class="muted small">Real people touched, scrolled, typed or moved the mouse. "Not confirmed" opened a page and did nothing: a quick look or a hidden robot. Robots are never mixed into the numbers below.</p>
<form class="a-card a-inline" method="get" action="/admin/visitors">
    <input type="hidden" name="days" value="{{ $days }}"><input type="hidden" name="who" value="{{ $filters['who'] }}">
    @foreach (['country' => 'Every country', 'source' => 'Every source', 'device' => 'Every device'] as $k => $all)
        <select name="{{ $k }}" aria-label="{{ ucfirst($k) }}"><option value="">{{ $all }}</option>
            @foreach ($options[$k] as $v => $name)<option value="{{ $v }}" @selected(($filters[$k] ?? '') === (string) $v)>{{ $name }}</option>@endforeach</select>
    @endforeach
    <button class="a-btn sm">Show</button>
    @if (count($filters) > 1)<a class="a-btn sm ghost" href="/admin/visitors?days={{ $days }}&who={{ $filters['who'] }}">Clear</a>@endif
</form>

<div class="a-stats">
    <div class="a-stat"><strong>{{ number_format($now->visitors) }}</strong><span>People (estimate)<br>{{ $change($now->visitors, $before->visitors) }}</span></div>
    <div class="a-stat"><strong>{{ number_format($now->visits) }}</strong><span>Visits<br>{{ $change($now->visits, $before->visits) }}</span></div>
    <div class="a-stat"><strong>{{ $clock($now->seconds) }}</strong><span>Average time per visit<br>{{ $change($now->seconds, $before->seconds) }}</span></div>
    <div class="a-stat"><strong>{{ $now->visits ? number_format($now->pages / $now->visits, 1) : 0 }}</strong><span>Pages per visit<br>{{ number_format($now->pages) }} pages opened</span></div>
    <div class="a-stat"><strong>{{ number_format($online) }}</strong><span>On the website now<br>last 2 minutes</span></div>
    <div class="a-stat"><strong>{{ number_format($now->returning) }}</strong><span>Came back on another day<br>(estimate)</span></div>
    <div class="a-stat"><strong>{{ $pct($now->quick, $now->visits) }}</strong><span>Left at once<br>one page, under 10 seconds</span></div>
    <div class="a-stat"><strong>{{ number_format($now->whatsapp) }}</strong><span>Tapped WhatsApp<br>{{ $pct($now->whatsapp, $now->visits) }} of visits</span></div>
</div>

@php $charts = [[$days === 1 ? 'Visits by hour today' : 'Visits per day', $chart]]; if ($days > 1) $charts[] = ['Busiest hours (best times to post)', $hours]; @endphp
<div class="v-two">
@foreach ($charts as [$title, $rows])
    @php $max = max(1, collect($rows)->max('n')); $step = max(1, (int) ceil(count($rows) / 8)); @endphp
    <section class="a-card">
        <h2>{{ $title }}</h2>
        <div class="v-plot">
            <span class="v-max">{{ number_format($max) }}</span>
            <div class="v-cols">
                @foreach ($rows as $i => $r)
                    <div class="v-col" tabindex="0" aria-label="{{ $r['full'] }}: {{ $r['n'] }} visits"><i style="height:{{ $r['n'] ? max(2, round($r['n'] / $max * 100, 1)) : 0 }}%"></i>
                        <b @class(['l' => $i < count($rows) / 4, 'r' => $i >= count($rows) * .75])>{{ $r['full'] }}<br>{{ number_format($r['n']) }} {{ $r['n'] === 1 ? 'visit' : 'visits' }}</b></div>
                @endforeach
            </div>
            <div class="v-x">@foreach ($rows as $i => $r)<span>{{ $i % $step === 0 ? $r['label'] : '' }}</span>@endforeach</div>
        </div>
        <details class="a-more"><summary>See the numbers</summary>
            @foreach ($rows as $r)@if ($r['n'])<div class="a-row"><span>{{ $r['full'] }}</span><strong>{{ number_format($r['n']) }}</strong></div>@endif @endforeach
        </details>
    </section>
@endforeach
</div>

@php
    $name = [
        'countries' => fn ($r) => [Visitors::countryName($r->name), $r->name ? $link(['country' => $r->name]) : null],
        'cities' => fn ($r) => [$r->name.', '.Visitors::countryName($r->country), null],
        'sources' => fn ($r) => [Visitors::SOURCES[$r->name] ?? $r->name, $link(['source' => $r->name])],
        'posts' => fn ($r) => [$r->name.' '.($postTitles[$r->name]->title ?? ''), isset($postTitles[$r->name]) && \App\Support\Access::can('posts') ? '/admin/posts/'.$postTitles[$r->name]->id : null],
        'devices' => fn ($r) => [$r->name, $link(['device' => $r->name])],
        'websites' => fn ($r) => [$r->name, null],
    ];
    $tables = [
        ['sources', 'Where they come from', $sources, 'No visits in this period yet.'],
        ['posts', 'Posts that brought them', $posts, 'No visits from our posts in this period yet.'],
        ['countries', 'Countries', $countries, 'No visits in this period yet.'],
        ['cities', 'Cities', $cities, 'No cities yet. In Cloudflare, open rehospace.com, then Rules, Settings, Managed Transforms, and turn on "Add visitor location headers".'],
        ['devices', 'Devices', $devices, 'No visits in this period yet.'],
        ['websites', 'Other websites that link to us', $websites, 'None in this period.'],
    ];
@endphp
<div class="v-two">
@foreach ($tables as [$key, $title, $rows, $none])
    <section class="a-card">
        <h2>{{ $title }}</h2>
        @if ($rows->isEmpty())<p class="muted">{{ $none }}</p>@else
        @php $max = max(1, $rows->max('n')); @endphp
        <div class="v-scroll"><table class="v-table"><thead><tr><th>Name</th><th>Visits</th><th>Average time</th><th title="Tapped WhatsApp or Call, or left a number">Asked us</th></tr></thead><tbody>
            @foreach ($rows as $r)
                @php [$text, $href] = $name[$key]($r); @endphp
                <tr><td>@if ($href)<a href="{{ $href }}">{{ $text }}</a>@else{{ $text }}@endif<i style="width:{{ max(1, round($r->n / $max * 100)) }}%"></i></td>
                    <td>{{ number_format($r->n) }}</td><td>{{ $clock($r->seconds) }}</td><td>{{ $r->asked }} <small class="muted">({{ $pct($r->asked, $r->n) }})</small></td></tr>
            @endforeach
        </tbody></table></div>
        @if ($key === 'cities')<p class="muted small">Phone networks often show the city of the network (many appear as Dar es Salaam), so read cities as a guide.</p>@endif
        @endif
    </section>
@endforeach
</div>

<section class="a-card">
    <h2>Pages</h2>
    @if ($pages->isEmpty())<p class="muted">No pages opened in this period yet.</p>@else
    @php $max = max(1, $pages->max('n')); @endphp
    <div class="v-scroll"><table class="v-table"><thead><tr><th>Page</th><th>Opened</th><th>Average time</th><th title="Visits that ended on this page">Left from here</th></tr></thead><tbody>
        @foreach ($pages as $p)
            <tr><td>{{ $p->page === '/' ? '/ (home, English)' : ($p->page === '/sw' ? '/sw (home, Kiswahili)' : ($p->page === '/404' ? 'Page not found' : $p->page)) }}<i style="width:{{ max(1, round($p->n / $max * 100)) }}%"></i></td>
                <td>{{ number_format($p->n) }}</td><td>{{ $clock($p->seconds) }}</td><td>{{ number_format($exits[$p->page] ?? 0) }}</td></tr>
        @endforeach
    </tbody></table></div>@endif
</section>

<section class="a-card">
    <h2>From visit to request</h2>
    @foreach (['Visits' => $now->visits, 'Tapped WhatsApp' => $now->whatsapp, 'Tapped Call' => $now->called, 'Left a number' => $now->leads] as $label => $n)
        <div class="a-row"><span>{{ $label }}</span><strong>{{ number_format($n) }} <small class="muted" style="display:inline">{{ $label === 'Visits' ? '' : $pct($n, $now->visits) }}</small></strong></div>
    @endforeach
    <p class="muted small">App downloads in this period, from everywhere: {{ number_format($downloads) }}.</p>
</section>

<section class="a-card" id="robots">
    <h2>Robots</h2>
    @if ($robots->isEmpty())<p class="muted">No robots in this period yet.</p>@else
    @php $max = max(1, $robots->max('n')); @endphp
    <div class="v-scroll"><table class="v-table"><thead><tr><th>Robot</th><th>What it is</th><th>Pages opened</th></tr></thead><tbody>
        @foreach ($robots as $r)<tr><td>{{ $r->name }}<i style="width:{{ max(1, round($r->n / $max * 100)) }}%"></i></td><td>{{ $r->kind }}</td><td>{{ number_format($r->n) }}</td></tr>@endforeach
    </tbody></table></div>
    <p class="muted small">Search engine robots are good: they put us on Google. Link previews appear when someone shares our link in WhatsApp or Facebook. The country, source and device choices do not apply to robots.</p>@endif
</section>

<section class="a-card">
    <h2>Latest visits</h2>
    @forelse ($recent as $v)
        <details class="a-more v-visit"><summary><span><strong>{{ $v->city ? $v->city.', ' : '' }}{{ Visitors::countryName($v->country) }}</strong>
            <small class="muted">{{ $v->started_at->timezone(Visitors::TZ)->format('d M H:i') }} · {{ Visitors::SOURCES[$v->source] ?? $v->source }}{{ $v->post_code ? ' · '.$v->post_code : '' }} · {{ $v->device }}, {{ $v->system }} · {{ $v->pages }} {{ $v->pages === 1 ? 'page' : 'pages' }} · {{ $clock($v->seconds) }}</small></span>
            @if ($v->left_number)<span class="a-chip ok">Left a number</span>@elseif ($v->whatsapp)<span class="a-chip ok">WhatsApp</span>@elseif ($v->called)<span class="a-chip ok">Call</span>@endif</summary>
            @foreach ($v->views as $p)<div class="a-row"><span>{{ $p->page }}</span><span class="muted">{{ $clock($p->seconds) }}</span></div>@endforeach
        </details>
    @empty
        <p class="muted">No visits in this period yet.</p>
    @endforelse
</section>
<p class="muted small">Times are East Africa time. Your own visits are not counted while you are signed in here, People are counted by a scrambled form of their address and browser, so two people sharing one network and phone type can count as one. Visits are kept for 12 months.</p>
@endsection
