@extends('admin.layout')
@section('title', 'Partners and talent')
@section('content')
<h1>Partners and talent</h1>
<nav class="a-pills"><a href="/admin/partners" @class(['on' => $kind === 'partner'])>Partners</a><a href="/admin/partners?kind=talent" @class(['on' => $kind === 'talent'])>Talent</a></nav>
@if (! $on)<div class="a-alert warn">This is switched off: visitors get "page not found" and nobody can apply. Turn it on on the Home page when you are ready.</div>@endif
@if ($kind === 'partner')
    <p class="muted small">Partners do client work under the RehoSpace name. They apply, you approve them with their share, they accept the agreement with an SMS code, and then you can give them jobs in Orders.</p>
    @if (! $ready)<div class="a-alert warn">The agreement is still a draft. Have a lawyer read it, then tick the approval box below. Until then no partner can sign.</div>@endif
    @if ($owner)
    <details class="a-card"><summary><strong>The partner agreement</strong> <span class="muted small">{{ $ready ? 'approved' : 'draft' }}</span></summary>
        <form method="post" action="/admin/partners/agreement" class="mt">@csrf
            <p class="muted small">{NAME}, {PHONE}, {SHARE} and {DATE} are filled in for each partner. Changing the text does not change agreements already signed.</p>
            <label for="ag-sw">Swahili</label><textarea id="ag-sw" name="sw" rows="14" maxlength="30000" required>{{ old('sw', $sw) }}</textarea>
            <label for="ag-en">English</label><textarea id="ag-en" name="en" rows="14" maxlength="30000" required>{{ old('en', $en) }}</textarea>
            <label class="a-check"><input type="checkbox" name="ready" value="1" @checked($ready)> I approve this text. Partners may sign it.</label>
            <button class="a-btn sm">Save agreement</button>
        </form></details>
    @endif
@else
    <p class="muted small">People companies can hire. The website shows only first name, skills and town, and only with the person's consent. Employer requests arrive in Leads (source "talent").</p>
@endif
@forelse ($people as $p)
    <a class="a-card a-row a-rowlink" href="/admin/partners/{{ $p->id }}"><span><strong>{{ $p->name }}</strong><small class="muted">{{ $p->headline }}{{ $p->city ? ' · '.$p->city : '' }}{{ $p->share_percent ? ' · '.$p->share_percent.'%' : '' }}</small></span>
        <span class="a-chip {{ ['active' => 'ok', 'applied' => 'warn', 'approved' => 'warn'][$p->status] ?? 'off' }}">{{ \App\Models\Professional::STATUSES[$p->status] }}</span></a>
@empty
    <div class="a-card"><p class="muted">Nobody yet.</p></div>
@endforelse
{{ $people->links('admin.pages') }}
@endsection
