@extends('admin.layout')
@section('title', $a->name())
@section('content')
<p class="small"><a href="/admin/agents">&larr; Company agents</a></p>
<div class="a-head"><h1>{{ $a->name() }}</h1><span class="a-chip {{ $a->status === 'active' ? 'ok' : 'off' }}">{{ $a->status === 'active' ? 'Active' : 'Paused' }}</span></div>
<section class="a-card"><p>Code <strong>{{ $a->code }}</strong> · <a href="tel:+{{ $a->subscriber->phone }}">+{{ $a->subscriber->phone }}</a>{{ $a->area ? ' · '.$a->area : '' }}</p>
    <p class="small">Link for clients: <code>{{ rtrim(config('site.url'), '/') }}/a/{{ $a->code }}</code></p>
    @if ($canEdit)<form method="post" action="/admin/agents/{{ $a->id }}/toggle">@csrf<button class="a-btn sm ghost">{{ $a->status === 'active' ? 'Pause this agent' : 'Make active again' }}</button></form>@endif
</section>
@include('admin.earnings', ['type' => 'agent', 'personId' => $a->id])
<section class="a-card"><h2>Payments in our systems</h2>
    @forelse ($sales as $s)
        <div class="a-row"><span>{{ $s->title() }}<br><small class="muted">{{ \App\Models\StoreProduct::money($s->amount_tzs) }} · {{ $s->happened_at?->timezone('Africa/Dar_es_Salaam')->format('d M Y') }}{{ $s->phone ? ' · +'.$s->phone : '' }}{{ $s->no_earning ? ' · no commission: '.(\App\Models\AgentSale::NO_EARNING[$s->no_earning] ?? $s->no_earning) : '' }}</small></span>
            @if ($s->reversed_at)<span class="a-chip off">Cancelled</span>
            @elseif ($canEdit)<form method="post" action="/admin/agents/sales/{{ $s->id }}/cancel" data-confirm="Cancel the commission on this payment? Use it for refunds and mistakes.">@csrf<button class="a-link small">Cancel</button></form>@endif</div>
    @empty
        <p class="muted">None yet.</p>
    @endforelse
</section>
<section class="a-card"><h2>Clients</h2>
    @if ($canEdit)<details class="a-more" @if ($errors->any()) open @endif><summary class="small">Link a customer we already had</summary>
        @foreach ($errors->all() as $e)<p class="a-err">{{ $e }}</p>@endforeach
        <form method="post" action="/admin/agents/{{ $a->id }}/clients">@csrf
            <label for="lc-p">Customer's phone</label><input id="lc-p" name="phone" type="tel" maxlength="20" value="{{ old('phone') }}" required>
            <label for="lc-n">Name</label><input id="lc-n" name="name" maxlength="120" value="{{ old('name') }}">
            <p class="muted small">Client orders paid from now on count for this agent. Payments inside RehoPOS, PillPointOne, DaycareMIS and PushSMS count only for customers who signed up with the agent's code.</p>
            <button class="a-btn sm">Link</button></form></details>@endif
    @forelse ($leads as $l)
        <div class="a-row"><span>{{ $l->business ?: $l->name }}<br><small class="muted">{{ $l->phone }} · {{ $l->created_at->format('d M Y') }} · {{ $l->status }}</small></span>
            @if (\App\Support\Access::can('orders', 'edit'))<a class="a-link" href="/admin/orders/new?lead={{ $l->id }}">Make an order</a>@endif</div>
    @empty
        <p class="muted">No clients yet.</p>
    @endforelse
</section>
@endsection
