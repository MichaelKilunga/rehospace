@extends('admin.layout')
@section('title', 'Programmes')
@section('content')
<div class="a-head"><h1>Programmes</h1>@if ($canEdit)<a class="a-btn sm" href="/admin/programmes/new"><i class="fas fa-plus"></i> New programme</a>@endif</div>
@if (! $on)<div class="a-alert warn">Programmes are switched off: /programmes shows "not found" and payment links do not open. Turn on "Programmes" on the Home page when the first intake is ready.</div>@endif

@if ($secret !== null)
<details class="a-card" @if ($secret === '') open @endif>
    <summary><strong>Connect RehoForms (once)</strong></summary>
    <ol class="small mt">
        <li>In PushSMS, make the application form (RehoForms, "Semina / Mafunzo" template works). Ask for: name, phone, college, course and year, IPT dates, interests.</li>
        <li>In the form's settings, open "Tuma kila usajili kwenye mfumo wako (webhook)" and paste:
            <br>Address: <code>{{ $hook }}</code>
            <br>Secret: @if ($secret !== '')<code>{{ $secret }}</code>@else <em>make one below first</em>@endif</li>
        <li>Paste the form's link (…/f/abc123) into the programme here. Applications then arrive by themselves.</li>
    </ol>
    <form method="post" action="/admin/programmes/secret" @if ($secret !== '') data-confirm="Make a new secret? Every programme form in PushSMS must get the new one." @endif>@csrf<button class="a-btn sm {{ $secret ? 'ghost' : '' }}">{{ $secret ? 'Make a new secret' : 'Make the secret' }}</button></form>
</details>
@endif

@forelse ($programmes as $p)
    <a class="a-card a-row a-rowlink" href="/admin/programmes/{{ $p->id }}">
        <span><strong>{{ $p->title_en }}</strong>
            <small class="muted">{{ $p->typeLabel(false) }}{{ $p->starts_on ? ' · starts '.$p->starts_on->format('d M Y') : '' }}{{ $p->seats ? ' · '.$p->seats.' seats' : '' }} ·
                {{ $p->counts['pending'] ?? 0 }} to review · {{ $p->counts['accepted'] ?? 0 }} to pay · {{ $p->counts['admitted'] ?? 0 }} admitted{{ $p->form_slug ? '' : ' · no RehoForms link yet' }}</small></span>
        <span class="a-chip {{ ['open' => 'ok', 'closed' => 'off', 'draft' => 'warn'][$p->status] }}">{{ ucfirst($p->status) }}</span>
    </a>
@empty
    <div class="a-card"><p class="muted">No programmes yet.</p></div>
@endforelse
@endsection
