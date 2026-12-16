@extends('admin.layout')
@section('title', 'Money')
@section('content')
@php
    $tzs = fn ($n) => 'TZS '.number_format((int) $n);
    $bars = function ($rows) {
        $max = max(1, (int) collect($rows)->max());
        return collect($rows)->map(fn ($n) => ['n' => (int) $n, 'w' => $n > 0 ? max(2, round($n / $max * 100)) : 0]);
    };
    $used = collect($sources)->filter(fn ($l, $k) => $bySource[$k] > 0);
@endphp
<div class="a-head"><h1>Money</h1>
    <nav class="a-pills">@foreach ([4, 8, 13] as $w)<a href="/admin/money?weeks={{ $w }}" @class(['on' => $w === $weeks])>{{ $w }} weeks</a>@endforeach</nav>
</div>

<div class="a-stats">
    <div class="a-stat"><strong>{{ $tzs($total) }}</strong><span>Came in, {{ $weeks }} weeks</span></div>
    <div class="a-stat"><strong>{{ $tzs($byWeek->last()['total']) }}</strong><span>This week</span></div>
    <div class="a-stat"><strong>{{ $tzs($owed) }}</strong><span>We owe agents and partners</span></div>
    <a class="a-stat" href="/admin/leads?status=new"><strong>{{ $waiting }}</strong><span>People waiting for a call</span></a>
</div>

<section class="a-card">
    <h2>From visit to payment</h2>
    <div class="a-bars">
        @foreach ($bars($funnel) as $label => $b)
            <div class="a-bar"><span class="a-bar-label">{{ $label }}</span><span class="a-bar-track"><span style="width: {{ $b['w'] }}%"></span></span><strong>{{ number_format($b['n']) }}</strong></div>
        @endforeach
    </div>
    <p class="muted small mt">Visits are counted from 16 December 2026. Only the number of times a page opened is kept, nothing about who opened it.</p>
</section>

<section class="a-card">
    <h2>Money in, by week</h2>
    @if ($total === 0)
        <p class="muted">No payments in these weeks yet.</p>
    @else
        <div class="a-bars">
            @foreach ($bars($byWeek->pluck('total', 'label')) as $label => $b)
                <div class="a-bar"><span class="a-bar-label">{{ $label }}</span><span class="a-bar-track"><span style="width: {{ $b['w'] }}%"></span></span><strong>{{ number_format($b['n']) }}</strong></div>
            @endforeach
        </div>
        <div class="a-scroll mt"><table class="a-table">
            <thead><tr><th>Week</th>@foreach ($used as $l)<th>{{ $l }}</th>@endforeach<th>Total</th></tr></thead>
            <tbody>
            @foreach ($byWeek->reverse() as $w)<tr><td>{{ $w['label'] }}</td>@foreach ($used as $k => $l)<td>{{ number_format($w['by'][$k]) }}</td>@endforeach<td><strong>{{ number_format($w['total']) }}</strong></td></tr>@endforeach
            </tbody>
        </table></div>
    @endif
    <p class="muted small mt">Amounts in TZS. Subscriptions paid inside RehoPOS, PillPointOne, DaycareMIS and PushSMS appear here only when an agent brought the customer; see each system for the rest.</p>
</section>

@foreach (['Where the numbers came from' => $leadSources, 'Leads by country' => $countries, 'Most opened pages' => $pages] as $title => $rows)
    <section class="a-card">
        <h2>{{ $title }}</h2>
        @if (collect($rows)->isEmpty())
            <p class="muted">Nothing in these weeks yet.</p>
        @else
            <div class="a-bars">
                @foreach ($bars($rows) as $label => $b)
                    <div class="a-bar"><span class="a-bar-label" title="{{ $label }}">{{ $label }}</span><span class="a-bar-track"><span style="width: {{ $b['w'] }}%"></span></span><strong>{{ number_format($b['n']) }}</strong></div>
                @endforeach
            </div>
        @endif
    </section>
@endforeach
@endsection
