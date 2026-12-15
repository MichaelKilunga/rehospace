@extends('admin.layout')
@section('title', $m->title)
@section('content')
<p class="small"><a href="/admin/messages">&larr; Messages</a></p>
<div class="a-head"><h1>{{ $m->title }}</h1><span class="a-chip {{ ['draft' => 'off', 'sending' => 'warn', 'sent' => 'ok'][$m->status] ?? '' }}">{{ ucfirst($m->status) }}</span></div>

<section class="a-card">
    <h2>What they get</h2>
    <pre class="a-sms">{{ $m->smsFor('sw') }}</pre>
    <p class="small muted">{{ $parts }} SMS each · English members get the same text with "{{ \App\Support\SmsText::stopLine('en') }}".</p>
    <p class="small">For: {{ $m->topics ? collect($m->topics)->map(fn ($t) => \App\Models\Subscriber::topicLabel($t))->implode(', ') : 'everyone' }}{{ $m->learners_only ? ' · learners only' : '' }}{{ $m->lang !== 'all' ? ' · '.strtoupper($m->lang).' members' : '' }}@if ($m->profile) · level/interest: {{ collect($m->profile)->map(fn ($v, $k) => \App\Models\Subscriber::PROFILE[$k === 'interest' ? 'interests' : $k][$v][1] ?? $v)->implode(', ') }}@endif</p>
</section>

@if ($m->status === 'draft')
    <section class="a-card">
        <h2>Ready to send</h2>
        <p><strong>{{ number_format($count) }}</strong> people{{ $byLang->isNotEmpty() ? ' ('.$byLang->map(fn ($n, $l) => strtoupper($l).' '.$n)->implode(', ').')' : '' }} · about <strong>{{ number_format($count * $parts) }}</strong> SMS.</p>
        <p class="small muted">Today: {{ number_format($sentToday) }} of {{ number_format($limit) }} SMS used.</p>
        @if ($canEdit)
            <div class="a-actions wrap">
                @if ($count > 0)
                    <form method="post" action="/admin/messages/{{ $m->id }}/send" data-confirm="Send this SMS to {{ $count }} people now? It cannot be stopped once it starts.">@csrf<button class="a-btn"><i class="fas fa-paper-plane"></i> Send to {{ number_format($count) }}</button></form>
                @endif
                <a class="a-btn ghost" href="/admin/messages/{{ $m->id }}/edit">Edit</a>
                <form method="post" action="/admin/messages/{{ $m->id }}/delete" data-confirm="Delete this draft?">@csrf<button class="a-link">Delete draft</button></form>
            </div>
        @endif
    </section>
@else
    <div class="a-stats">
        <div class="a-stat"><strong>{{ number_format($m->recipients) }}</strong><span>People</span></div>
        <div class="a-stat"><strong>{{ number_format($m->sent_count) }}</strong><span>Sent</span></div>
        <div class="a-stat"><strong>{{ number_format($m->failed_count) }}</strong><span>Failed</span></div>
        <div class="a-stat"><strong>{{ number_format($m->skipped_count) }}</strong><span>Skipped (stopped)</span></div>
    </div>
    <p class="small muted">Sent {{ $m->sent_at?->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') }}{{ $m->sender ? ' by '.$m->sender->name : ' by the owner' }}.{{ $m->status === 'sending' ? ' Still going out: refresh in a minute.' : '' }}</p>
    @if ($failed->isNotEmpty())
        <section class="a-card"><h2>Not delivered</h2>
            @foreach ($failed as $d)<div class="a-row"><span>{{ $d->subscriber?->name }} <small class="muted">{{ $d->subscriber ? \App\Support\Phone::pretty($d->subscriber->phone) : '' }}</small></span><small class="bad">{{ $d->error }}</small></div>@endforeach
        </section>
    @endif
@endif
@endsection
