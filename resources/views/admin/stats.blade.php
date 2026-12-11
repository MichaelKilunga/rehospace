@extends('admin.layout')
@section('title', 'Stats')
@section('content')
@php
    // One measure per list, one hue, the number written beside each bar (no colour key needed).
    $bars = function ($rows) {
        $max = max(1, (int) collect($rows)->max());
        return collect($rows)->map(fn ($n) => ['n' => $n, 'w' => max(2, round($n / $max * 100))]);
    };
@endphp
<div class="a-head"><h1>Stats</h1>
    <nav class="a-pills">
        @foreach ($periods as $d => $label)<a href="/admin/stats?days={{ $d }}" @class(['on' => $d === $days])>{{ $label }}</a>@endforeach
    </nav>
</div>

<section class="a-card">
    <h2>From post to sale</h2>
    <div class="a-bars">
        @foreach ($bars($funnel) as $label => $b)
            <div class="a-bar"><span class="a-bar-label">{{ $label }}</span><span class="a-bar-track"><span style="width: {{ $b['w'] }}%"></span></span><strong>{{ number_format($b['n']) }}</strong></div>
        @endforeach
    </div>
    <p class="muted small mt">Licence revenue: <strong>TZS {{ number_format($revenue) }}</strong> · Leads: <strong>{{ $leads }}</strong></p>
</section>

@foreach (['Clicks by platform' => $byPlatform, 'Clicks by product' => $byProduct, 'Clicks by time of day' => $bySlot, 'Downloads by product' => $downloadsByProduct] as $title => $rows)
    <section class="a-card">
        <h2>{{ $title }}</h2>
        @if (collect($rows)->isEmpty())
            <p class="muted">No data for this period yet.</p>
        @else
            <div class="a-bars">
                @foreach ($bars($rows) as $label => $b)
                    <div class="a-bar"><span class="a-bar-label">{{ $label }}</span><span class="a-bar-track"><span style="width: {{ $b['w'] }}%"></span></span><strong>{{ number_format($b['n']) }}</strong></div>
                @endforeach
            </div>
        @endif
    </section>
@endforeach

<section class="a-card">
    <h2>Top 10 posts by clicks</h2>
    @forelse ($top as $code => $row)
        <a class="a-row a-rowlink" href="{{ $row['post'] ? '/admin/posts/'.$row['post']->id : '#' }}">
            <span><strong>{{ $code }}</strong> <small class="muted">{{ $row['post']?->title }}</small></span>
            <strong>{{ $row['n'] }}</strong>
        </a>
    @empty
        <p class="muted">No clicks yet.</p>
    @endforelse
</section>

<section class="a-card">
    <h2>Recent installs and purchases</h2>
    @forelse ($recentInstalls as $e)
        <div class="a-row">
            <span><strong>{{ $e->business_name ?: 'No name' }}</strong>
                <small class="muted">{{ $e->event === 'licence_bought' ? 'Bought a licence'.($e->offer ? ' ('.$e->offer.')' : '') : 'Installed' }} · {{ $e->product }}{{ $e->ref ? ' · from '.$e->ref : '' }} · {{ $e->happened_at->timezone('Africa/Dar_es_Salaam')->format('d M H:i') }}</small></span>
            @if ($e->amount_tzs)<strong>{{ number_format($e->amount_tzs) }}</strong>@endif
        </div>
    @empty
        <p class="muted">None yet.</p>
    @endforelse
</section>
@endsection
