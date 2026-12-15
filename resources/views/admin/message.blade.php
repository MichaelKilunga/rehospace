@extends('admin.layout')
@section('title', $m->title)
@section('content')
<p class="small"><a href="/admin/messages">&larr; Messages</a></p>
<div class="a-head"><h1>{{ $m->title }}</h1><span class="a-chip {{ ['draft' => 'off', 'sending' => 'warn', 'sent' => 'ok'][$m->status] ?? '' }}">{{ ucfirst($m->status) }}</span></div>

<section class="a-card">
    <h2>What they get</h2>
    @if ($m->hasSms())
    <h3>SMS</h3>
    <pre class="a-sms">{{ $m->smsFor('sw') }}</pre>
    <p class="small muted">{{ $parts }} SMS each · English members get the same text with "{{ \App\Support\SmsText::stopLine('en') }}".</p>
    @endif
    @if ($emailHtml)
    <h3>Email: {{ $m->email_subject }}</h3>
    <div class="a-card">{!! $emailHtml !!}</div>
    <p class="small muted">From RehoSpace, with a stop link at the end. Replies go to {{ config('hub.mail.reply_to') }}.</p>
    @endif
    <p class="small">For: {{ $m->topics ? collect($m->topics)->map(fn ($t) => \App\Models\Subscriber::topicLabel($t))->implode(', ') : 'everyone' }}{{ $m->learners_only ? ' · learners only' : '' }}{{ $m->lang !== 'all' ? ' · '.strtoupper($m->lang).' members' : '' }}@if ($m->profile) · level/interest: {{ collect($m->profile)->map(fn ($v, $k) => \App\Models\Subscriber::PROFILE[$k === 'interest' ? 'interests' : $k][$v][1] ?? $v)->implode(', ') }}@endif</p>
</section>

@if ($m->status === 'draft')
    <section class="a-card">
        <h2>Ready to send</h2>
        @if ($m->hasSms())
        <p>SMS: <strong>{{ number_format($count) }}</strong> people{{ $byLang->isNotEmpty() ? ' ('.$byLang->map(fn ($n, $l) => strtoupper($l).' '.$n)->implode(', ').')' : '' }} · about <strong>{{ number_format($count * $parts) }}</strong> SMS.</p>
        <p class="small muted">Today: {{ number_format($sentToday) }} of {{ number_format($limit) }} SMS used.</p>
        @endif
        @if ($m->hasEmail())
        <p>Email: <strong>{{ number_format($emailCount) }}</strong> people who confirmed their email.</p>
        <p class="small muted">Today: {{ number_format($emailsToday) }} of {{ number_format($emailLimit) }} emails used.{{ $emailOn ? '' : ' Sending by email is switched off.' }}</p>
        @endif
        @if ($canEdit)
            <div class="a-actions wrap">
                @if ($emailOn && $m->hasEmail() && $testTo)
                    <form method="post" action="/admin/messages/{{ $m->id }}/test-email">@csrf<button class="a-btn ghost"><i class="fas fa-envelope"></i> Send a test to {{ $testTo }}</button></form>
                @endif
                @if ($count + $emailCount > 0)
                    <form method="post" action="/admin/messages/{{ $m->id }}/send" data-confirm="{{ $m->hasEmail() ? "Send now: $count by SMS, $emailCount by email?" : "Send this SMS to $count people now?" }} It cannot be stopped once it starts.">@csrf<button class="a-btn"><i class="fas fa-paper-plane"></i> Send to {{ $m->hasEmail() ? number_format($count).' by SMS, '.number_format($emailCount).' by email' : number_format($count) }}</button></form>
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
    @if ($m->email_people)
        @foreach ($byChannel as $ch => $n)
        <p class="small">{{ $ch === 'email' ? 'Email' : 'SMS' }}: {{ $n['sent'] ?? 0 }} sent, {{ $n['failed'] ?? 0 }} failed, {{ $n['skipped'] ?? 0 }} skipped, {{ ($n['pending'] ?? 0) + ($n['sending'] ?? 0) }} waiting.</p>
        @endforeach
        <p class="small muted">"Sent" means our mail server accepted it. Emails that bounce later are not counted here.</p>
    @endif
    @if ($failed->isNotEmpty())
        <section class="a-card"><h2>Not delivered</h2>
            @foreach ($failed as $d)<div class="a-row"><span>{{ $d->subscriber?->name }} <small class="muted">{{ $d->subscriber ? \App\Support\Phone::pretty($d->subscriber->phone) : '' }}</small></span><small class="bad">{{ $d->error }}</small></div>@endforeach
        </section>
    @endif
@endif
@endsection
