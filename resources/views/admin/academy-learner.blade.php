@extends('admin.layout')
@section('title', $l->first_name)
@section('content')
@php $tz = 'Africa/Dar_es_Salaam'; [$doneN, $allN] = $l->counts(); @endphp
<p class="small"><a href="/admin/academy">&larr; Reho Academy</a></p>
<div class="a-head"><h1>{{ $l->first_name }}</h1>
    @if (! $l->active)<span class="a-chip off">Off</span>@elseif ($l->isPaid())<span class="a-chip ok">Open until {{ $l->paid_until->timezone($tz)->format('d M Y') }}</span>@else<span class="a-chip warn">Not paid</span>@endif
</div>
<section class="a-card">
    <div class="a-row"><span>Track</span><strong>{{ $l->track->name_en }}</strong></div>
    @if ($l->is_child)
        <div class="a-row"><span>Username</span><span>{{ $l->username }}</span></div>
        <div class="a-row"><span>Age group</span><span>{{ \App\Models\AcademyLearner::AGE_GROUPS[$l->age_group][1] ?? '—' }}{{ $l->school_level ? ' · '.$l->school_level : '' }}</span></div>
        <div class="a-row"><span>Parent</span><span>{{ $l->owner->name ?: '—' }} · {{ \App\Support\Phone::pretty($l->owner->phone) }}</span></div>
    @else
        <div class="a-row"><span>Phone</span><span>{{ $l->owner->name ? $l->owner->name.' · ' : '' }}{{ \App\Support\Phone::pretty($l->owner->phone) }}</span></div>
    @endif
    <div class="a-row"><span>Lessons done</span><span>{{ $doneN }} of {{ $allN }}</span></div>
    <div class="a-row"><span>Last seen</span><span>{{ $l->last_seen_at?->timezone($tz)->format('d M Y H:i') ?? 'never' }}</span></div>
</section>
<div class="a-actions wrap">
    @if (\App\Support\Access::isOwner())
        <form method="post" action="/admin/academy/learners/{{ $l->id }}/view-as">@csrf<button class="a-btn sm ghost"><i class="fas fa-user-secret"></i> View as</button></form>
    @endif
    @if ($canEdit)
        <form method="post" action="/admin/academy/learners/{{ $l->id }}/toggle" data-confirm="{{ $l->active ? 'Turn off '.$l->first_name.'? They are signed out.' : 'Turn on '.$l->first_name.' again?' }}">@csrf<button class="a-btn sm ghost">{{ $l->active ? 'Turn off' : 'Turn on' }}</button></form>
    @endif
</div>
@if ($canEdit)
    <details class="a-card mt"><summary><strong>Open access by hand</strong> (scholarship, test, cash paid at the office)</summary>
        <form method="post" action="/admin/academy/learners/{{ $l->id }}/access" class="mt">@csrf
            <label for="a-u">Open until (empty: close now)</label>
            <input id="a-u" name="until" type="date" value="{{ $l->paid_until?->timezone($tz)->format('Y-m-d') }}">
            <label for="a-n">Why (kept in the audit log)</label>
            <input id="a-n" name="note" maxlength="120" required>
            <button class="a-btn">Save</button>
        </form>
    </details>
@endif
<section class="a-card mt">
    <h2>Progress</h2>
    @forelse ($courses as $c)
        <p class="mb-0"><strong>{{ $c->title_en }}</strong>{{ $c->published ? '' : ' (draft)' }}</p>
        @foreach ($c->lessons as $les)
            <div class="a-row"><span class="small">{{ $les->title_en }}</span><span class="small">{{ isset($done[$les->id]) ? '✓ '.\Illuminate\Support\Carbon::parse($done[$les->id])->timezone($tz)->format('d M') : '—' }}</span></div>
        @endforeach
    @empty
        <p class="muted">No courses in this track yet.</p>
    @endforelse
</section>
@if ($orders->isNotEmpty())
<section class="a-card">
    <h2>Payments</h2>
    @foreach ($orders as $o)
        <a class="a-row a-rowlink" href="/admin/academy/orders/{{ $o->id }}"><span class="small">{{ $o->created_at->timezone($tz)->format('d M Y') }} · {{ $o->period }} · {{ \App\Models\StoreProduct::money($o->amount_tzs) }}</span><span class="a-chip">{{ $o->status }}</span></a>
    @endforeach
</section>
@endif
@endsection
