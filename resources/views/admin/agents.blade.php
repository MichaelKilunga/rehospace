@extends('admin.layout')
@section('title', 'Agents')
@section('content')
<h1>Company agents</h1>
@if (! $on)<div class="a-alert warn">Agents are switched off: their area and links do not open. Turn on "Agents" on the Home page when you are ready.</div>@endif
<p class="muted small">One code per agent. They earn when a client order marked with their code is paid, and when a customer who signed up with their code pays in RehoPOS, PillPointOne, DaycareMIS or PushSMS. PillPointOne's own agents stay on pillpointone.com.</p>
@if ($owner)
<details class="a-card" @if ($flat == 0 && $rates->sum() == 0) open @endif><summary><strong>Commission</strong> <span class="muted small">{{ $mode === 'flat' ? 'one rate: '.$flat.'%' : 'a rate per kind of order' }}</span></summary>
    <form method="post" action="/admin/agents/rates" class="mt">@csrf
        <label class="a-check"><input type="radio" name="mode" value="flat" @checked($mode === 'flat')> One rate on everything, payments in our systems too</label>
        <label>Rate % <input name="flat" type="number" step="0.1" min="0" max="90" value="{{ $flat }}"></label>
        <label class="a-check mt"><input type="radio" name="mode" value="per_kind" @checked($mode === 'per_kind')> A rate for each kind</label>
        <div class="a-inline">@foreach ($kinds as $k => $l)<label>{{ $l }} % <input name="rate[{{ $k }}]" type="number" step="0.1" min="0" max="90" value="{{ $rates[$k] }}"></label>@endforeach</div>
        <label class="mt">Payments in our systems: how many payments of one customer earn <input name="app_limit" type="number" min="0" max="1000" value="{{ $appLimit }}"></label>
        <p class="muted small">0 = every payment, for as long as the customer pays. 1 = the first payment only.</p>
        <label class="mt">Cross-sale rate % <input name="cross" type="number" step="0.1" min="0" max="90" value="{{ \App\Models\Setting::get('agents.cross', '') }}" placeholder="same as above"></label>
        <p class="muted small">Used when the customer already uses another RehoSpace product (e.g. a RehoPOS owner who now buys PushSMS). Never higher than the normal rate. Empty = the normal rate.</p>
        <label class="mt">Customers who bring customers: their reward % <input name="customer" type="number" step="0.1" min="0" max="90" value="{{ $customerRate }}"></label>
        <p class="muted small">The page where members get their own link opens only when this is above 0 and the "Customers bring customers" switch is on.</p>
        <p class="muted small">0% means no commission. A change applies to orders paid from then on; past earnings never change. The website never shows these numbers.</p>
        <button class="a-btn sm">Save commission</button>
    </form>
</details>
@endif
@if ($canEdit)
<details class="a-card" @if ($errors->any()) open @endif><summary><strong>Add an agent</strong></summary>
    @foreach ($errors->all() as $e)<p class="a-err">{{ $e }}</p>@endforeach
    <form method="post" action="/admin/agents" class="mt">@csrf
        <label for="a-n">Name</label><input id="a-n" name="name" maxlength="80" value="{{ old('name') }}" required>
        <label for="a-p">Phone (they sign in with it)</label><input id="a-p" name="phone" type="tel" maxlength="20" value="{{ old('phone') }}" required>
        <label for="a-a">Area</label><input id="a-a" name="area" maxlength="80" value="{{ old('area') }}">
        <button class="a-btn sm mt">Approve and send the code by SMS</button>
    </form></details>
@endif
@if ($applied->isNotEmpty())
<section class="a-card"><h2>Applications</h2>
    @foreach ($applied as $l)
        <div class="a-row"><span><strong>{{ $l->name ?: $l->phone }}</strong><br><small class="muted">{{ $l->phone }}{{ $l->business ? ' · '.$l->business : '' }}{{ $l->message ? ' · '.\Illuminate\Support\Str::limit($l->message, 120) : '' }}</small></span>
            @if ($canEdit)<form method="post" action="/admin/agents" data-confirm="Approve this agent and send their code by SMS?">@csrf<input type="hidden" name="lead_id" value="{{ $l->id }}"><input type="hidden" name="name" value="{{ \Illuminate\Support\Str::limit($l->name ?: 'Agent', 80, '') }}"><input type="hidden" name="phone" value="{{ $l->phone }}"><input type="hidden" name="area" value="{{ \Illuminate\Support\Str::limit($l->business, 80, '') }}"><button class="a-btn sm">Approve</button></form>@endif</div>
    @endforeach
</section>
@endif
@forelse ($agents as $a)
    <a class="a-card a-row a-rowlink" href="/admin/agents/{{ $a->id }}"><span><strong>{{ $a->name() }}</strong>{{ $a->kind === 'customer' ? ' (customer)' : '' }}<small class="muted">{{ $a->code }} · {{ $a->area ?: 'no area' }} · {{ $a->leads_count }} clients · owed {{ \App\Models\StoreProduct::money((int) ($owed[$a->id] ?? 0)) }}</small></span>
        <span class="a-chip {{ $a->status === 'active' ? 'ok' : 'off' }}">{{ $a->status === 'active' ? 'Active' : 'Paused' }}</span></a>
@empty
    <div class="a-card"><p class="muted">No agents yet.</p></div>
@endforelse
{{ $agents->links('admin.pages') }}
@endsection
