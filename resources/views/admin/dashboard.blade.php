@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
@if ($checks)
    <section class="a-card">
        <h2>Needs your attention</h2>
        @foreach ($checks as [$level, $text, $href])
            <a class="a-check {{ $level }}" href="{{ $href }}"><i class="fas {{ $level === 'bad' ? 'fa-circle-exclamation' : 'fa-triangle-exclamation' }}"></i><span>{{ $text }}</span><i class="fas fa-chevron-right"></i></a>
        @endforeach
    </section>
@else
    <div class="a-alert ok"><i class="fas fa-circle-check"></i> Everything is fine.</div>
@endif

<div class="a-stats">
    @foreach ($today as $label => $n)
        <div class="a-stat"><strong>{{ number_format($n) }}</strong><span>{{ $label }}</span></div>
    @endforeach
</div>

<section class="a-card">
    <div class="a-head"><h2>Coming up</h2><a class="a-link small" href="/admin/posts">All posts</a></div>
    @forelse ($upcoming as $p)
        <a class="a-row a-rowlink" href="/admin/posts/{{ $p->id }}">
            <span><strong>{{ $p->publish_at->timezone('Africa/Dar_es_Salaam')->format('D d M, H:i') }}</strong> · {{ $p->code }}
                <small class="muted">{{ $p->title }} · {{ $p->productName() }}</small></span>
            @if ($p->status === 'draft')<span class="a-chip warn">Paused</span>@else<span class="a-chip">Scheduled</span>@endif
        </a>
    @empty
        <p class="muted">No posts scheduled.</p>
    @endforelse
</section>

<div class="a-stats">
    @foreach ($stats as $label => $n)
        <div class="a-stat"><strong>{{ number_format($n) }}</strong><span>{{ $label }}</span></div>
    @endforeach
</div>

<section class="a-card" id="accounts">
    <h2>Social accounts</h2>
    @foreach ($platforms as $key => [$label, $icon])
        @php $acc = $accounts[$key] ?? null; @endphp
        <div class="a-row">
            <span><i class="{{ $icon }}"></i> {{ $label }}
                @if ($acc)<small class="ok">Connected{{ $acc->name ? ': '.$acc->name : '' }}{{ $acc->token_expires_at ? ' · expires '.$acc->token_expires_at->timezone('Africa/Dar_es_Salaam')->format('d M Y') : '' }}</small>@endif
            </span>
            @if ($key === 'tiktok')
                @if ($acc)
                    <span class="a-actions">
                        <a class="a-btn sm" href="/admin/tiktok/post">Post video</a>
                        <form method="post" action="/admin/connect/tiktok/disconnect">@csrf<button class="a-link">Disconnect</button></form>
                    </span>
                @else
                    <a class="a-btn sm" href="/admin/connect/tiktok">Connect TikTok</a>
                @endif
            @elseif ($key === 'meta')
                @if ($accounts['facebook'] ?? null)
                    <span class="a-actions">
                        <small class="ok">{{ $accounts['facebook']->name }}{{ ($accounts['instagram'] ?? null) ? ' + '.$accounts['instagram']->name : '' }}{{ $accounts['facebook']->token_expires_at ? ' · expires '.$accounts['facebook']->token_expires_at->timezone('Africa/Dar_es_Salaam')->format('d M Y') : '' }}</small>
                        <form method="post" action="/admin/connect/meta/disconnect">@csrf<button class="a-link">Disconnect</button></form>
                    </span>
                @else
                    <a class="a-btn sm" href="/admin/connect/meta">Connect Facebook</a>
                @endif
            @elseif (in_array($key, ['linkedin', 'pinterest'], true))
                @if ($acc)
                    <span class="a-actions">
                        @if ($key === 'pinterest')<a class="a-link" href="/admin/connect/pinterest/boards">{{ $acc->extra['board'] ?? 'Choose board' }}</a>@if (config('hub.pinterest.mode') !== 'production')<small class="muted">by hand until Pinterest gives Standard access</small>@else<form method="post" action="/admin/connect/pinterest/test" data-confirm="Pin the next scheduled post now? It will be public.">@csrf<button class="a-link">Pin the next post now</button></form>@endif @endif
                        <form method="post" action="/admin/connect/{{ $key }}/disconnect">@csrf<button class="a-link">Disconnect</button></form>
                    </span>
                @else
                    <a class="a-btn sm" href="/admin/connect/{{ $key }}">Connect {{ $label }}</a>
                @endif
            @else
                <small class="muted">Posted by hand for now</small>
            @endif
        </div>
    @endforeach
</section>

<section class="a-card" id="switches">
    <h2>Switches</h2>
    <p class="muted">Every feature starts off. You decide what to turn on.</p>
    @foreach ($switches as $key => $s)
        <form method="post" action="/admin/switch/{{ $key }}" class="a-row">@csrf
            <span>{{ $s['label'] }}</span>
            <button class="a-switch {{ $s['on'] ? 'on' : '' }}" aria-pressed="{{ $s['on'] ? 'true' : 'false' }}">{{ $s['on'] ? 'ON' : 'OFF' }}</button>
        </form>
    @endforeach
</section>

<section class="a-card">
    <div class="a-head"><h2>New leads</h2><a class="a-link small" href="/admin/leads">All leads</a></div>
    @forelse ($leads as $l)
        <div class="a-row">
            <span><strong>{{ $l->business ?: $l->name ?: 'No name' }}</strong>
                <small class="muted">{{ $l->source }}{{ $l->product ? ' · '.$l->product : '' }}{{ $l->ref ? ' · '.$l->ref : '' }} · {{ $l->created_at->diffForHumans() }}</small></span>
            @if ($l->phone)<a class="a-btn sm ghost" href="tel:+{{ $l->phone }}">Call</a>@endif
        </div>
    @empty
        <p class="muted">None yet.</p>
    @endforelse
</section>
@endsection
