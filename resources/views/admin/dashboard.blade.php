@extends('admin.layout')
@section('title', 'Dashibodi')
@section('content')
<a class="a-btn wide" href="/admin/today"><i class="fas fa-calendar-day"></i> Machapisho ya leo</a>
<div class="a-stats mt">
    @foreach ($stats as $label => $n)
        <div class="a-stat"><strong>{{ $n }}</strong><span>{{ $label }}</span></div>
    @endforeach
</div>

<section class="a-card">
    <h2>Mitandao ya kijamii</h2>
    @foreach ($platforms as $key => [$label, $icon])
        @php $acc = $accounts[$key] ?? null; @endphp
        <div class="a-row">
            <span><i class="{{ $icon }}"></i> {{ $label }}
                @if ($acc)<small class="ok">Imeunganishwa{{ $acc->name ? ': '.$acc->name : '' }}</small>@endif
            </span>
            @if ($key === 'tiktok')
                @if ($acc)
                    <span class="a-actions">
                        <a class="a-btn sm" href="/admin/tiktok/post">Post video</a>
                        <form method="post" action="/admin/connect/tiktok/disconnect">@csrf<button class="a-link">Ondoa</button></form>
                    </span>
                @else
                    <a class="a-btn sm" href="/admin/connect/tiktok">Connect TikTok</a>
                @endif
            @elseif ($key === 'meta')
                @if ($accounts['facebook'] ?? null)
                    <span class="a-actions">
                        <small class="ok">{{ $accounts['facebook']->name }}{{ ($accounts['instagram'] ?? null) ? ' + '.$accounts['instagram']->name : '' }}</small>
                        <form method="post" action="/admin/connect/meta/disconnect">@csrf<button class="a-link">Ondoa</button></form>
                    </span>
                @else
                    <a class="a-btn sm" href="/admin/connect/meta">Connect Facebook</a>
                @endif
            @else
                <small class="muted">Kwa mkono kwa sasa</small>
            @endif
        </div>
    @endforeach
</section>

<section class="a-card">
    <h2>Swichi</h2>
    <p class="muted">Kila kipengele kinaanza kimezimwa. Wewe ndiye unawasha.</p>
    @foreach ($switches as $key => $s)
        <form method="post" action="/admin/switch/{{ $key }}" class="a-row">@csrf
            <span>{{ $s['label'] }}</span>
            <button class="a-switch {{ $s['on'] ? 'on' : '' }}" aria-pressed="{{ $s['on'] ? 'true' : 'false' }}">{{ $s['on'] ? 'ON' : 'OFF' }}</button>
        </form>
    @endforeach
</section>

<section class="a-card">
    <h2>Wateja wapya</h2>
    @forelse ($leads as $l)
        <div class="a-row">
            <span><strong>{{ $l->business ?: $l->name ?: 'Bila jina' }}</strong>
                <small class="muted">{{ $l->source }}{{ $l->product ? ' · '.$l->product : '' }}{{ $l->ref ? ' · '.$l->ref : '' }} · {{ $l->created_at->diffForHumans() }}</small></span>
            @if ($l->phone)<a class="a-btn sm ghost" href="tel:+{{ $l->phone }}">Piga</a>@endif
        </div>
    @empty
        <p class="muted">Bado hakuna.</p>
    @endforelse
</section>
@endsection
