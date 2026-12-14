@extends('admin.layout')
@section('title', 'Store')
@section('content')
@php
    $tz = 'Africa/Dar_es_Salaam';
    $chip = ['pending' => 'warn', 'completed' => 'ok', 'failed' => 'off', 'expired' => 'off', 'amount_mismatch' => 'bad', 'refunded' => 'off'];
@endphp
<div class="a-head"><h1>Learning store</h1>@if ($canEdit)<a class="a-btn sm" href="/admin/store/products/new"><i class="fas fa-plus"></i> New product</a>@endif</div>
@if (! $on)<div class="a-alert warn">The store is switched off: its pages show "not found". Turn on "Learning store" on the Home page when the first product is ready.</div>@endif
@if (! $payReady)<div class="a-alert warn">Payments are not set up: add RehoSpace's own Snippe key on the <a href="/admin/payments">Payments</a> page. Until then, product pages show a WhatsApp button instead of "Pay".</div>@endif
@if (! $stampReady)<p class="small muted">E-books download without the buyer's name stamped on them (qpdf is not installed on the server).</p>@endif

<div class="a-stats">
    <div class="a-stat"><strong>{{ \App\Models\StoreProduct::money((int) $total) }}</strong><span>Sales, last 30 days</span></div>
    <div class="a-stat"><strong>{{ number_format($count) }}</strong><span>Paid orders, 30 days</span></div>
    <div class="a-stat"><strong>{{ $products->where('active', true)->count() }}</strong><span>Products on sale</span></div>
    <div class="a-stat"><strong>{{ $coupons->where('active', true)->count() }}</strong><span>Active coupons</span></div>
</div>

@if ($byProduct->isNotEmpty() || $byRef->isNotEmpty())
<section class="a-card">
    <h2>Last 30 days</h2>
    @foreach ($byProduct as $r)
        <div class="a-row"><span>{{ $r->product?->title_en }}</span><span>{{ $r->n }} · {{ \App\Models\StoreProduct::money((int) $r->tzs) }}</span></div>
    @endforeach
    @if ($byRef->isNotEmpty())
        <p class="small muted mt mb-0">Brought by posts: @foreach ($byRef as $r){{ $r->ref }} {{ $r->n }} ({{ \App\Models\StoreProduct::money((int) $r->tzs) }})@if (! $loop->last) · @endif @endforeach</p>
    @endif
</section>
@endif

<section class="a-card">
    <h2>Products</h2>
    @forelse ($products as $p)
        <div class="a-row">
            <span><strong>{{ $p->title_en }}</strong> <small class="muted">{{ $p->typeLabel(false) }} · {{ collect($p->offers())->map(fn ($v, $a) => ($a === 'buy' ? '' : ucfirst($a).' ').($v ? \App\Models\StoreProduct::money($v) : 'free'))->implode(' / ') }}{{ $p->pro_access !== 'none' ? ' · Pro: '.$p->pro_access : '' }}</small></span>
            <span>
                <span class="a-chip {{ $p->active ? 'ok' : 'off' }}">{{ $p->active ? 'On sale' : 'Hidden' }}</span>
                @if ($canEdit)<a class="a-link small" href="/admin/store/products/{{ $p->id }}">Edit</a>@endif
            </span>
        </div>
    @empty
        <p class="muted">No products yet.</p>
    @endforelse
</section>

<section class="a-card">
    <h2>Coupons</h2>
    @foreach ($coupons as $c)
        <div class="a-row">
            <span><strong>{{ $c->code }}</strong> <small class="muted">{{ $c->percent ? $c->percent.'% off' : \App\Models\StoreProduct::money((int) $c->amount_off).' off' }}{{ $c->product ? ' · '.$c->product->title_en : ' · any product' }} · used {{ $c->used }}{{ $c->max_uses ? ' of '.$c->max_uses : '' }}{{ $c->expires_at ? ' · until '.$c->expires_at->timezone($tz)->format('d M Y') : '' }}{{ $c->note ? ' · '.$c->note : '' }}</small></span>
            @if ($canEdit)
                <form method="post" action="/admin/store/coupons/{{ $c->id }}/toggle">@csrf<button class="a-chip {{ $c->active ? 'ok' : 'off' }}" style="border:0;cursor:pointer">{{ $c->active ? 'On' : 'Off' }}</button></form>
            @else
                <span class="a-chip {{ $c->active ? 'ok' : 'off' }}">{{ $c->active ? 'On' : 'Off' }}</span>
            @endif
        </div>
    @endforeach
    @if ($canEdit)
        <details class="mt"><summary><strong>New coupon</strong></summary>
            <form method="post" action="/admin/store/coupons" class="mt">@csrf
                <label for="c-code">Code (letters, numbers, dashes)</label>
                <input id="c-code" name="code" value="{{ old('code') }}" maxlength="30" required>
                <label for="c-pc">Percent off</label>
                <input id="c-pc" name="percent" inputmode="numeric" value="{{ old('percent') }}">
                <label for="c-amt">Or TZS off</label>
                <input id="c-amt" name="amount_off" inputmode="numeric" value="{{ old('amount_off') }}">
                <label for="c-p">Only for</label>
                <select id="c-p" name="store_product_id"><option value="">Any product</option>@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->title_en }}</option>@endforeach</select>
                <label for="c-max">Most uses (empty: no limit)</label>
                <input id="c-max" name="max_uses" inputmode="numeric" value="{{ old('max_uses') }}">
                <label for="c-exp">Ends on (empty: never)</label>
                <input id="c-exp" name="expires_at" type="date" value="{{ old('expires_at') }}">
                <label for="c-note">Note (e.g. which college)</label>
                <input id="c-note" name="note" maxlength="120" value="{{ old('note') }}">
                <button class="a-btn">Add coupon</button>
            </form>
        </details>
    @endif
</section>

<div class="a-head mt"><h2>Orders</h2>
    <form method="get" class="a-inline">
        <select name="status"><option value="">All</option>@foreach (array_keys($chip) as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>@endforeach</select> <button class="a-btn sm ghost">Show</button>
    </form>
</div>
@forelse ($orders as $o)
    <a class="a-card a-row a-rowlink" href="/admin/store/orders/{{ $o->id }}">
        <span><strong>{{ $o->product?->title_en }}</strong>
            <small class="muted">{{ $o->created_at->timezone($tz)->format('d M H:i') }} · {{ $o->subscriber?->name ?: \App\Support\Phone::pretty($o->phone) }} · {{ \App\Models\StoreProduct::money($o->amount_tzs) }} · {{ $o->reference }}</small></span>
        <span class="a-chip {{ $chip[$o->status] ?? '' }}">{{ ucfirst(str_replace('_', ' ', $o->status)) }}</span>
    </a>
@empty
    <div class="a-card"><p class="muted">No orders yet.</p></div>
@endforelse
{{ $orders->links('admin.pages') }}
@endsection
