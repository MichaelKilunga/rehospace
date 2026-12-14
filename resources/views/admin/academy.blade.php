@extends('admin.layout')
@section('title', 'Reho Academy')
@section('content')
@php
    $tz = 'Africa/Dar_es_Salaam';
    $chip = ['pending' => 'warn', 'completed' => 'ok', 'failed' => 'off', 'expired' => 'off', 'amount_mismatch' => 'bad', 'refunded' => 'off'];
@endphp
<div class="a-head"><h1>Reho Academy</h1>@if ($on)<a class="a-link small" href="/academy" target="_blank" rel="noopener">Open the page</a>@endif</div>
@if (! $on)<div class="a-alert warn">Reho Academy is switched off: its pages show "not found". Set the prices and the live class for each track, open the tracks, then turn on "Reho Academy" on the Home page.</div>@endif
@if (! $payReady)<div class="a-alert warn">Payments are not set up: add the Snippe key on the <a href="/admin/payments">Payments</a> page. Parents see a WhatsApp button instead of "Pay"; you can still open access by hand on a learner's page.</div>@endif

<div class="a-stats">
    <div class="a-stat"><strong>{{ \App\Models\StoreProduct::money((int) $total) }}</strong><span>Paid, last 30 days</span></div>
    <div class="a-stat"><strong>{{ number_format($count) }}</strong><span>Payments, 30 days</span></div>
    <div class="a-stat"><strong>{{ $tracks->sum('paid_count') }}</strong><span>Learners with open access</span></div>
    <div class="a-stat"><strong>{{ $tracks->sum('courses_count') }}</strong><span>Courses</span></div>
</div>

<section class="a-card">
    <h2>Tracks</h2>
    @foreach ($tracks as $t)
        <a class="a-row a-rowlink" href="/admin/academy/tracks/{{ $t->id }}">
            <span><strong>{{ $t->name_en }}</strong> <small class="muted">{{ $t->price_month_tzs !== null ? \App\Models\StoreProduct::money($t->price_month_tzs).'/month' : 'no monthly price' }} · {{ $t->price_term_tzs !== null ? \App\Models\StoreProduct::money($t->price_term_tzs).'/term' : 'no term price' }} · {{ $t->liveLabel(false) ?? 'no live class set' }} · {{ $t->paid_count }} learning · {{ $t->courses_count }} courses</small></span>
            <span class="a-chip {{ $t->active ? 'ok' : 'off' }}">{{ $t->active ? 'Open' : 'Closed' }}</span>
        </a>
    @endforeach
</section>

<section class="a-card">
    <h2>School terms</h2>
    <p class="small muted">Paying "per term" opens the lessons until the end of the term running now (or the next one).</p>
    @forelse ($terms as $term)
        <div class="a-row"><span>{{ $term->name }} <small class="muted">{{ $term->starts_on->format('d M Y') }} – {{ $term->ends_on->format('d M Y') }}</small></span>
            @if ($canEdit)<form method="post" action="/admin/academy/terms/{{ $term->id }}/delete" data-confirm="Remove {{ $term->name }}?">@csrf<button class="a-link small">Remove</button></form>@endif
        </div>
    @empty
        <p class="muted">No terms yet: only monthly payment is offered.</p>
    @endforelse
    @if ($canEdit)
        <form method="post" action="/admin/academy/terms" class="a-inline mt">@csrf
            <label>Name <input name="name" placeholder="Term 1, 2027" required></label>
            <label>Starts <input name="starts_on" type="date" required></label>
            <label>Ends <input name="ends_on" type="date" required></label>
            <button class="a-btn sm">Add term</button>
        </form>
    @endif
</section>

<div class="a-head mt"><h2>Learners</h2>
    <form method="get" class="a-inline"><input name="q" value="{{ request('q') }}" placeholder="Name, username or phone"> <button class="a-btn sm ghost">Find</button></form>
</div>
@forelse ($learners as $l)
    <a class="a-card a-row a-rowlink" href="/admin/academy/learners/{{ $l->id }}">
        <span><strong>{{ $l->first_name }}</strong>{{ $l->is_child ? ' ('.$l->username.')' : '' }}
            <small class="muted">{{ $l->track->name_en }} · {{ $l->is_child ? 'parent ' : '' }}{{ $l->owner->name ?: \App\Support\Phone::pretty($l->owner->phone) }}</small></span>
        @if (! $l->active)<span class="a-chip off">Off</span>
        @elseif ($l->isPaid())<span class="a-chip ok">Until {{ $l->paid_until->timezone($tz)->format('d M') }}</span>
        @else<span class="a-chip warn">Not paid</span>@endif
    </a>
@empty
    <div class="a-card"><p class="muted">No learners yet.</p></div>
@endforelse
{{ $learners->links('admin.pages') }}

<h2 class="mt">Recent payments</h2>
@forelse ($orders as $o)
    <a class="a-card a-row a-rowlink" href="/admin/academy/orders/{{ $o->id }}">
        <span><strong>{{ collect($o->lines)->pluck('name')->implode(', ') }}</strong>
            <small class="muted">{{ $o->created_at->timezone($tz)->format('d M H:i') }} · {{ $o->period }} · {{ \App\Models\StoreProduct::money($o->amount_tzs) }} · {{ $o->reference }}</small></span>
        <span class="a-chip {{ $chip[$o->status] ?? '' }}">{{ ucfirst(str_replace('_', ' ', $o->status)) }}</span>
    </a>
@empty
    <div class="a-card"><p class="muted">No payments yet.</p></div>
@endforelse
@endsection
