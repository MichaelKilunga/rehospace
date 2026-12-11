@extends('admin.layout')
@section('title', 'Dashibodi')
@section('content')
@if ($checks)
    <section class="a-card">
        <h2>Yanayohitaji wewe</h2>
        @foreach ($checks as [$level, $text, $href])
            <a class="a-check {{ $level }}" href="{{ $href }}"><i class="fas {{ $level === 'bad' ? 'fa-circle-exclamation' : 'fa-triangle-exclamation' }}"></i><span>{{ $text }}</span><i class="fas fa-chevron-right"></i></a>
        @endforeach
    </section>
@else
    <div class="a-alert ok"><i class="fas fa-circle-check"></i> Kila kitu kiko sawa.</div>
@endif

<div class="a-stats">
    @foreach ($today as $label => $n)
        <div class="a-stat"><strong>{{ number_format($n) }}</strong><span>{{ $label }}</span></div>
    @endforeach
</div>

<section class="a-card">
    <div class="a-head"><h2>Yanayofuata</h2><a class="a-link small" href="/admin/posts">Yote</a></div>
    @forelse ($upcoming as $p)
        <a class="a-row a-rowlink" href="/admin/posts/{{ $p->id }}">
            <span><strong>{{ $p->publish_at->timezone('Africa/Dar_es_Salaam')->format('D d M, H:i') }}</strong> · {{ $p->code }}
                <small class="muted">{{ $p->title }} · {{ $p->productName() }}</small></span>
            @if ($p->status === 'draft')<span class="a-chip warn">Imesimamishwa</span>@else<span class="a-chip">Ratibani</span>@endif
        </a>
    @empty
        <p class="muted">Hakuna chapisho kwenye ratiba.</p>
    @endforelse
</section>

<div class="a-stats">
    @foreach ($stats as $label => $n)
        <div class="a-stat"><strong>{{ number_format($n) }}</strong><span>{{ $label }}</span></div>
    @endforeach
</div>

<section class="a-card" id="mitandao">
    <h2>Mitandao ya kijamii</h2>
    @foreach ($platforms as $key => [$label, $icon])
        @php $acc = $accounts[$key] ?? null; @endphp
        <div class="a-row">
            <span><i class="{{ $icon }}"></i> {{ $label }}
                @if ($acc)<small class="ok">Imeunganishwa{{ $acc->name ? ': '.$acc->name : '' }}{{ $acc->token_expires_at ? ' · inaisha '.$acc->token_expires_at->timezone('Africa/Dar_es_Salaam')->format('d M Y') : '' }}</small>@endif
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
                        <small class="ok">{{ $accounts['facebook']->name }}{{ ($accounts['instagram'] ?? null) ? ' + '.$accounts['instagram']->name : '' }}{{ $accounts['facebook']->token_expires_at ? ' · inaisha '.$accounts['facebook']->token_expires_at->timezone('Africa/Dar_es_Salaam')->format('d M Y') : '' }}</small>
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

<section class="a-card" id="swichi">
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
    <div class="a-head"><h2>Wateja wapya</h2><a class="a-link small" href="/admin/leads">Wote</a></div>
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
