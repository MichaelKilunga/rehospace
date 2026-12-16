@extends('admin.layout')
@section('title', 'Familia')
@section('content')
@php
    $canEdit = \App\Support\Access::can('subscribers', 'edit');
    $P = \App\Models\Subscriber::PROFILE;
@endphp
<div class="a-head"><h1>Familia ya RehoSpace</h1>
    @if ($canEdit)<a class="a-btn sm ghost" href="/admin/subscribers.csv?{{ http_build_query(request()->only('status', 'topic', 'source', 'level', 'interest', 'q')) }}"><i class="fas fa-file-csv"></i> Download CSV</a>@endif
</div>
@unless (\App\Models\Setting::enabled('subscribers'))
    <div class="a-note mb">The Familia switch is <strong>OFF</strong>: the sign-up pages and the menu entry are hidden. Turn it on from the <a href="/admin#switches">Home page</a>.</div>
@endunless

<div class="a-stats">
    @foreach ($counts as $label => $n)<div class="a-stat"><strong>{{ number_format($n) }}</strong><span>{{ $label }}</span></div>@endforeach
</div>

<section class="a-card">
    <h2>By topic</h2>
    @foreach ($topicCounts as $k => $n)
        <div class="a-row"><span>{{ \App\Models\Subscriber::topicLabel($k) }}</span><strong>{{ number_format($n) }}</strong></div>
    @endforeach
    @if ($refs->isNotEmpty())
        <p class="muted small mt">Brought by posts: @foreach ($refs as $ref => $n){{ $ref }} {{ $n }}@if (! $loop->last) · @endif @endforeach</p>
    @endif
</section>

@if ($canEdit && \App\Models\Setting::enabled('subscriber_email'))
<details class="a-card"><summary>Emails that came back (not delivered)</summary>
    <form method="post" action="/admin/subscribers/bounced" class="mt">@csrf
        <label for="b-e">Paste the addresses, or the whole "could not be delivered" email</label><textarea id="b-e" name="emails" rows="4" required></textarea>
        <button class="a-btn sm">Stop writing to them</button>
    </form></details>
@endif

<form class="a-card a-filters" method="get" action="/admin/subscribers">
    <select name="status" aria-label="Status">
        @foreach (['active' => 'Members', 'stopped' => 'Stopped', 'all' => 'Everyone'] as $k => $v)<option value="{{ $k }}" @selected(request('status', 'active') === $k)>{{ $v }}</option>@endforeach
    </select>
    <select name="topic" aria-label="Topic">
        <option value="">Any topic</option>
        @foreach (\App\Models\Subscriber::TOPICS as $k => $l)<option value="{{ $k }}" @selected(request('topic') === $k)>{{ $l[1] }}</option>@endforeach
    </select>
    <select name="level" aria-label="Learner level">
        <option value="">Any level</option>
        @foreach ($P['level'] as $k => $l)<option value="{{ $k }}" @selected(request('level') === $k)>{{ $l[1] }}</option>@endforeach
    </select>
    <select name="interest" aria-label="Learner interest">
        <option value="">Any interest</option>
        @foreach ($P['interests'] as $k => $l)<option value="{{ $k }}" @selected(request('interest') === $k)>{{ $l[1] }}</option>@endforeach
    </select>
    <input name="q" value="{{ request('q') }}" placeholder="Name, phone or email" aria-label="Search">
    <button class="a-btn sm">Filter</button>
</form>

@forelse ($subs as $s)
    <section class="a-card">
        <div class="a-head"><strong>{{ $s->name ?: 'No name' }}</strong>
            @if ($s->unsubscribed_at)<span class="a-chip off">Stopped {{ $s->unsubscribed_at->timezone('Africa/Dar_es_Salaam')->format('d M') }}</span>
            @elseif ($s->source === 'learner')<span class="a-chip ok">Learner</span>@elseif (! $s->sms_ok)<span class="a-chip">Store account</span>@else<span class="a-chip">Member</span>@endif
            @if ($s->isPro())<span class="a-chip ok">Pro</span>@endif
        </div>
        <p class="small muted mb-0">{{ \App\Support\Phone::pretty($s->phone) }}{{ $s->email ? ' · '.$s->email.($s->email_ok ? ' (gets email)' : ($s->email_bounced_at ? ' (email does not arrive)' : ' (email not confirmed or stopped)')) : '' }} · {{ strtoupper($s->lang) }} · joined {{ $s->confirmed_at?->timezone('Africa/Dar_es_Salaam')->format('d M Y') }}{{ $s->ref ? ' · from '.$s->ref : '' }}</p>
        <p class="small mb-0">{{ collect($s->topics)->map(fn ($t) => \App\Models\Subscriber::topicLabel($t))->implode(' · ') }}</p>
        @if ($s->profile)
            <p class="small muted mb-0">{{ collect([
                $P['level'][$s->profile['level'] ?? ''][1] ?? null,
                collect($s->profile['interests'] ?? [])->map(fn ($i) => $P['interests'][$i][1] ?? $i)->implode(', ') ?: null,
                $P['situation'][$s->profile['situation'] ?? ''][1] ?? null,
                $P['mode'][$s->profile['mode'] ?? ''][1] ?? null,
                $s->profile['school'] ?? null,
            ])->filter()->implode(' · ') }}</p>
        @endif
        @if (\App\Support\Access::isOwner())
            <form method="post" action="/admin/subscribers/{{ $s->id }}/view-as" class="mt" style="display:inline-block">@csrf<button class="a-link small"><i class="fas fa-user-secret"></i> View as</button></form>
        @endif
        @if ($canEdit)
            <form method="post" action="/admin/subscribers/{{ $s->id }}/delete" class="mt" data-confirm="Delete {{ $s->name ?: 'this person' }} and all their details?">@csrf<button class="a-link small">Remove</button></form>
        @endif
    </section>
@empty
    <div class="a-card"><p class="muted">Nobody in this list yet.</p></div>
@endforelse
{{ $subs->links('admin.pages') }}
@endsection
