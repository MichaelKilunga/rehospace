@extends('admin.layout')
@section('title', $p->title_en)
@section('content')
@php $tz = 'Africa/Dar_es_Salaam'; $S = \App\Http\Controllers\Admin\ProgrammesAdminController::STATUSES; $chip = ['pending' => 'warn', 'accepted' => '', 'admitted' => 'ok', 'declined' => 'off', 'released' => 'off']; @endphp
<p class="small"><a href="/admin/programmes">&larr; Programmes</a></p>
<div class="a-head"><h1>{{ $p->title_en }}</h1>
    <span>@if ($canEdit)<a class="a-link small" href="/admin/programmes/{{ $p->id }}/edit">Edit</a> · <a class="a-link small" href="/admin/programmes/{{ $p->id }}/applications.csv">CSV</a>@endif</span></div>
<p class="small muted">{{ $p->typeLabel(false) }} · {{ ucfirst($p->status) }}{{ $p->starts_on ? ' · '.$p->starts_on->format('d M Y') : '' }}{{ $p->ends_on ? ' – '.$p->ends_on->format('d M Y') : '' }} · seats {{ $p->seats ?? 'no limit' }}, {{ $counts['admitted'] ?? 0 }} admitted · usual fee {{ \App\Models\StoreProduct::money((int) $p->fee_tzs) }} · pay within {{ $p->pay_days }} days
    @if ($p->form_url) · <a href="{{ $p->form_url }}" target="_blank" rel="noopener">application form</a>@else · <strong>no RehoForms link</strong>@endif</p>
<div class="a-pills mt">
    <a href="/admin/programmes/{{ $p->id }}" @class(['on' => ! $status])>All</a>
    @foreach ($S as $k => $l)<a href="/admin/programmes/{{ $p->id }}?status={{ $k }}" @class(['on' => $status === $k])>{{ $l }} ({{ $counts[$k] ?? 0 }})</a>@endforeach
</div>
@forelse ($apps as $a)
    <section class="a-card">
        <div class="a-head"><strong>{{ $a->name ?: 'No name' }}</strong><span class="a-chip {{ $chip[$a->status] ?? '' }}">{{ $S[$a->status] ?? $a->status }}</span></div>
        <p class="small muted mb-0">{{ $a->phone ? \App\Support\Phone::pretty($a->phone) : '' }}{{ $a->email ? ' · '.$a->email : '' }} · applied {{ $a->created_at->timezone($tz)->format('d M H:i') }} · {{ $a->form_reference }}
            @if ($a->decider) · decided by {{ $a->decider->name }}@endif</p>
        @if ($a->answers)
            <details class="mt"><summary class="small">Answers</summary>
                @foreach ($a->answers as $ans)<div class="a-row"><span class="small muted">{{ $ans['label'] }}</span><span class="small">{{ $ans['value'] }}</span></div>@endforeach
            </details>
        @endif
        @if ($a->status === 'accepted')<p class="small mt mb-0">Fee {{ \App\Models\StoreProduct::money((int) $a->fee_tzs) }} · pay by {{ $a->pay_until?->timezone($tz)->format('d M H:i') }} · <span class="muted">{{ $a->payUrl() }}</span></p>@endif
        @if ($a->note)<p class="small mt mb-0">Note: {{ $a->note }}</p>@endif
        @foreach ($a->payments as $pay)
            <p class="small mb-0">{{ $pay->reference }} · {{ \App\Models\StoreProduct::money($pay->amount_tzs) }} · {{ $pay->status }}{{ $pay->note ? ' ('.$pay->note.')' : '' }}
                @if ($pay->status === 'pending')<form method="post" action="/admin/programmes/payments/{{ $pay->id }}/check" style="display:inline">@csrf<button class="a-link small">check now</button></form>@endif</p>
        @endforeach
        @if ($canEdit)
            <div class="a-actions wrap mt">
                @if (in_array($a->status, ['pending', 'released', 'declined'], true))
                    <form method="post" action="/admin/programmes/applications/{{ $a->id }}/accept" class="a-inline">@csrf
                        <label>Fee TZS <input name="fee" inputmode="numeric" value="{{ $p->fee_tzs }}" style="width:8rem" required></label>
                        <button class="a-btn sm">Accept</button>
                    </form>
                @endif
                @if (in_array($a->status, ['pending', 'accepted'], true))
                    <details><summary class="small">Decline</summary>
                        <form method="post" action="/admin/programmes/applications/{{ $a->id }}/decline" class="mt">@csrf
                            <input name="reason" maxlength="200" placeholder="Reason (goes to them by SMS)" required>
                            <button class="a-btn sm ghost">Decline</button>
                        </form>
                    </details>
                @endif
                @if (in_array($a->status, ['accepted', 'released'], true))
                    <details><summary class="small">Paid another way</summary>
                        <form method="post" action="/admin/programmes/applications/{{ $a->id }}/admit" class="mt">@csrf
                            <input name="note" maxlength="200" placeholder="e.g. cash at the office, receipt 123" required>
                            <button class="a-btn sm ghost">Admit</button>
                        </form>
                    </details>
                @endif
            </div>
        @endif
    </section>
@empty
    <div class="a-card"><p class="muted">No applications here yet.</p></div>
@endforelse
{{ $apps->links('admin.pages') }}
@endsection
