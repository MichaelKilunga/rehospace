@extends('admin.layout')
@section('title', 'Workspace')
@section('content')
@php
    $canEdit = \App\Support\Access::can('workspace', 'edit');
    $tz = 'Africa/Dar_es_Salaam';
@endphp
<div class="a-head"><h1>RehoSpace Workspace</h1></div>
@unless (\App\Models\Setting::enabled('workspace') && \App\Models\Setting::enabled('accounts'))
    <div class="a-note mb">The <strong>Workspace</strong> switch{{ \App\Models\Setting::enabled('accounts') ? '' : ' (and RehoSpace accounts)' }} is <strong>OFF</strong>: customers cannot open /account/workspace and nothing is posted. Turn it on from the <a href="/admin#switches">Home page</a>.</div>
@endunless
@if (config('hub.tiktok.mode') !== 'production')
    <div class="a-note mb">TikTok is in <strong>sandbox</strong>: posts are "Only me" and only TikTok accounts added as sandbox testers can connect. Production starts after TikTok approves the app.</div>
@endif

<div class="a-stats">
    <div class="a-stat"><strong>{{ number_format($accounts->count()) }}</strong><span>Connected accounts</span></div>
    @foreach (['scheduled' => 'Scheduled', 'processing' => 'Processing', 'posted' => 'Posted', 'failed' => 'Failed'] as $k => $l)
        <a class="a-stat" href="/admin/workspace?status={{ $k }}"><strong>{{ number_format($counts[$k] ?? 0) }}</strong><span>{{ $l }}</span></a>
    @endforeach
</div>

<section class="a-card">
    <h2>Connected accounts</h2>
    @forelse ($accounts as $a)
        <div class="a-row">
            <span><i class="fab fa-{{ $a->platform }}"></i> <strong>{{ $a->name ?: $a->remote_id }}</strong>
                · <a href="/admin/customers/{{ $a->customer_id }}">{{ $a->customer?->business_name ?: $a->customer?->name ?: 'customer #'.$a->customer_id }}</a>
                <small class="muted">· since {{ $a->created_at->timezone($tz)->format('d M Y') }}{{ $a->usable() ? '' : ' · needs reconnecting' }}</small></span>
            @if ($canEdit)
                <form method="post" action="/admin/workspace/accounts/{{ $a->id }}/disconnect" data-confirm="Disconnect this account? Its scheduled posts will be cancelled.">@csrf<button class="a-link small">Disconnect</button></form>
            @endif
        </div>
    @empty
        <p class="muted">No customer has connected an account yet.</p>
    @endforelse
</section>

<section class="a-card">
    <div class="a-head"><h2>Posts{{ $status ? ': '.$status : '' }}</h2>@if ($status)<a class="a-link small" href="/admin/workspace">All</a>@endif</div>
    @forelse ($posts as $p)
        <div class="a-row">
            <span>
                <small class="muted">{{ $p->publish_at->timezone($tz)->format('d M H:i') }} · {{ $p->customer?->business_name ?: $p->customer?->name }} · {{ $p->account?->name }} · {{ $p->settings['privacy_level'] ?? '' }}</small><br>
                {{ \Illuminate\Support\Str::limit($p->caption ?: '(no caption)', 120) }}
                @if ($p->error)<br><small class="{{ $p->status === 'failed' ? 'bad' : 'muted' }}">{{ $p->error }}</small>@endif
            </span>
            <span><strong>{{ ucfirst($p->status) }}</strong>
                @if ($canEdit && $p->status === 'scheduled')
                    <form method="post" action="/admin/workspace/posts/{{ $p->id }}/cancel" data-confirm="Cancel this customer's post?">@csrf<button class="a-link small">Cancel</button></form>
                @endif
            </span>
        </div>
    @empty
        <p class="muted">No posts yet.</p>
    @endforelse
    {{ $posts->links() }}
</section>
@endsection
