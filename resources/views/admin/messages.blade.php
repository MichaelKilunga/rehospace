@extends('admin.layout')
@section('title', 'Messages')
@section('content')
<div class="a-head"><h1>Messages to Familia</h1>@if ($canEdit)<a class="a-btn sm" href="/admin/messages/new"><i class="fas fa-plus"></i> New message</a>@endif</div>
<p class="small muted">SMS sent or going out today: <strong>{{ number_format($sentToday) }}</strong> of {{ number_format($limit) }} allowed per day.</p>
@if ($emailOn)
<p class="small muted">Emails today: <strong>{{ number_format($emailsToday) }}</strong> of {{ number_format($emailLimit) }} allowed per day.</p>
@endif
@if (\App\Support\Access::isOwner())
    <details class="a-card"><summary><strong>Daily limits</strong></summary>
        <form method="post" action="/admin/messages/daily-limit" class="a-inline mt">@csrf
            <label>Most SMS per day <input name="limit" inputmode="numeric" value="{{ $limit }}" required></label>
            <label>Most emails per day <input name="email_limit" inputmode="numeric" value="{{ $emailLimit }}" required></label>
            <button class="a-btn sm">Save</button>
        </form>
    </details>
@endif
@forelse ($messages as $m)
    <a class="a-card a-row a-rowlink" href="/admin/messages/{{ $m->id }}">
        <span><strong>{{ $m->title }}</strong>
            <small class="muted">{{ $m->sent_at ? 'Sent '.$m->sent_at->timezone('Africa/Dar_es_Salaam')->format('d M H:i').' to '.number_format($m->recipients).($m->sender ? ' by '.$m->sender->name : '') : 'Draft' }}</small></span>
        <span class="a-chip {{ ['draft' => 'off', 'sending' => 'warn', 'sent' => 'ok'][$m->status] ?? '' }}">{{ ucfirst($m->status) }}</span>
    </a>
@empty
    <div class="a-card"><p class="muted">No messages yet.</p></div>
@endforelse
{{ $messages->links('admin.pages') }}
@endsection
