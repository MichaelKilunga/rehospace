@extends('admin.layout')
@section('title', 'Home')
@section('wide', '1')
@section('content')
@if ($calls->isNotEmpty())
<section class="a-card" id="calls">
    <div class="a-head"><h2>Who to call now</h2><a class="a-link small" href="/admin/leads?status=new">All {{ $waiting }} waiting</a></div>
    @foreach ($calls as $l)
        <div class="a-call">
            <div><strong>{{ $l->business ?: $l->name ?: '+'.$l->phone }}</strong>
                @if ($l->call_by?->isPast())<span class="a-chip bad">Late</span>@elseif ($l->call_by)<span class="a-chip">Before {{ $l->call_by->timezone('Africa/Dar_es_Salaam')->format($l->call_by->timezone('Africa/Dar_es_Salaam')->isToday() ? 'H:i' : 'D H:i') }}</span>@endif
                <small class="muted">{{ $l->name && $l->business ? $l->name.' · ' : '' }}{{ \App\Models\Lead::PRODUCT_NAMES[$l->product] ?? $l->product }}{{ $l->product ? ' · ' : '' }}{{ $l->source }}{{ $l->ref ? ' · '.$l->ref : '' }} · {{ $l->created_at->diffForHumans() }}</small>
                @if ($l->message)<small>{{ \Illuminate\Support\Str::limit($l->message, 140) }}</small>@endif</div>
            <div class="a-actions">
                <a class="a-btn sm" href="tel:+{{ $l->phone }}"><i class="fas fa-phone"></i> Call</a>
                <a class="a-btn sm ghost" href="{{ $l->whatsapp() }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> WhatsApp</a>
                <form method="post" action="/admin/leads/{{ $l->id }}">@csrf<button class="a-btn sm ghost" name="status" value="contacted"><i class="fas fa-check"></i> Done</button></form>
            </div>
        </div>
    @endforeach
</section>
@endif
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

<div class="a-cols">
<div>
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

</div>
<div>
<section class="a-card" id="accounts">
    <h2>Social accounts</h2>
    @foreach ($platforms as $key => [$label, $icon])
        @php
            $acc = $accounts[$key === 'meta' ? 'facebook' : $key] ?? null;
            $ig = $key === 'meta' ? ($accounts['instagram'] ?? null) : null;
            $health = ($ig?->extra['health']['ok'] ?? null) === false ? $ig->extra['health'] : ($acc?->extra['health'] ?? null);
            $bad = $health && $health['ok'] === false;
            $renews = in_array($key, ['tiktok', 'pinterest', 'google'], true) && $acc?->refresh_token;
        @endphp
        <div class="a-acc">
            <i class="{{ $icon }}"></i>
            <div><strong>{{ $label }}</strong>
                @if ($acc)
                    <small class="{{ $bad ? 'bad' : 'ok' }}">{{ $bad ? 'Not working' : 'Connected' }}: {{ $acc->name }}{{ $ig ? ' + '.$ig->name : '' }}</small>
                    @if ($bad)<small class="muted">{{ $health['error'] }}</small>@elseif ($health)<small class="muted">Checked {{ \Carbon\Carbon::parse($health['at'])->diffForHumans() }}</small>@endif
                    @if (! $renews && $acc->token_expires_at)<small class="muted">Expires {{ $acc->token_expires_at->copy()->timezone('Africa/Dar_es_Salaam')->format('d M Y') }}</small>@endif
                    @if ($key === 'pinterest' && config('hub.pinterest.mode') !== 'production')<small class="muted">Posted by hand until Pinterest gives Standard access</small>@endif
                @else
                    <small class="muted">{{ $key === 'threads' ? 'Posted by hand for now' : 'Not connected' }}</small>
                @endif
            </div>
            @if ($key !== 'threads')
            <div class="a-actions">
                @if (! $acc)
                    <a class="a-btn sm" href="/admin/connect/{{ $key }}">Connect {{ $key === 'meta' ? 'Facebook' : $label }}</a>
                @else
                    @if ($key === 'tiktok')<a class="a-btn sm" href="/admin/tiktok/post">Post video</a> <a class="a-btn sm ghost" href="/admin/tiktok/auto">TikTok settings</a>@endif
                    <form method="post" action="/admin/connect/{{ $key }}/check">@csrf<button class="a-btn sm ghost">Check</button></form>
                    <a class="a-btn sm {{ $bad ? '' : 'ghost' }}" href="/admin/connect/{{ $key }}">Reconnect</a>
                    @if ($key === 'pinterest')
                        <a class="a-link small" href="/admin/connect/pinterest/boards">Board: {{ $acc->extra['board'] ?? 'choose' }}</a>
                        @if (config('hub.pinterest.mode') === 'production')<form method="post" action="/admin/connect/pinterest/test" data-confirm="Pin the next scheduled post now? It will be public.">@csrf<button class="a-link small">Pin the next post now</button></form>@endif
                    @endif
                    @if ($key === 'google')
                        <a class="a-link small" href="/admin/connect/google/business">Business: {{ $acc->extra['business'] ?? 'choose' }}</a>
                        @if (! empty($acc->extra['location']))<form method="post" action="/admin/connect/google/test" data-confirm="Post the next scheduled post on Google now? It will be public, and will not post again later.">@csrf<button class="a-link small">Post the next one now</button></form>@endif
                    @endif
                    <form method="post" action="/admin/connect/{{ $key }}/disconnect" data-confirm="Disconnect {{ $label }}? Its posts will wait to be posted by hand.">@csrf<button class="a-link small">Disconnect</button></form>
                @endif
            </div>
            @endif
        </div>
    @endforeach
</section>
</div>
</div>

<section class="a-card" id="switches">
    <div class="a-head"><h2>Switches</h2><input type="search" data-filter=".a-switches" placeholder="Find a switch" aria-label="Find a switch" style="max-width:220px"></div>
    <p class="muted">Every feature starts off. You decide what to turn on.</p>
    <div class="a-switches">
        @foreach ($switches as $key => $s)
            <form method="post" action="/admin/switch/{{ $key }}" class="a-row">@csrf
                <span>{{ $s['label'] }}</span>
                <button class="a-switch {{ $s['on'] ? 'on' : '' }}" aria-pressed="{{ $s['on'] ? 'true' : 'false' }}" aria-label="{{ $s['label'] }}">{{ $s['on'] ? 'ON' : 'OFF' }}</button>
            </form>
        @endforeach
    </div>
</section>
@endsection
