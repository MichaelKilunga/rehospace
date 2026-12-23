@extends('admin.layout')
@section('title', 'Customers')
@section('content')
@php
    $canEdit = \App\Support\Access::can('customers', 'edit');
    $P = \App\Models\CustomerProduct::PRODUCTS;
@endphp
<div class="a-head"><h1>Customers (RehoSpace accounts)</h1></div>
@unless (\App\Models\Setting::enabled('accounts'))
    <div class="a-note mb">The <strong>RehoSpace accounts</strong> switch is <strong>OFF</strong>: customers cannot sign in at /account yet, and apps' reports are not received. You can still add customers and link products here. Turn it on from the <a href="/admin#switches">Home page</a>.</div>
@endunless

<div class="a-stats">
    @foreach ($counts as $label => $n)<div class="a-stat"><strong>{{ number_format($n) }}</strong><span>{{ $label }}</span></div>@endforeach
</div>

@if ($byProduct->isNotEmpty())
<section class="a-card">
    <h2>Linked products</h2>
    @foreach ($byProduct as $k => $n)
        <div class="a-row"><span>{{ $P[$k] ?? $k }}</span><strong>{{ number_format($n) }}</strong></div>
    @endforeach
</section>
@endif

@if ($canEdit)
<details class="a-card"><summary>Add a customer</summary>
    <form method="post" action="/admin/customers" class="mt">@csrf
        <label for="c-p">Phone (the account)</label><input id="c-p" name="phone" inputmode="tel" placeholder="0712 345 678" required value="{{ old('phone') }}">
        <label for="c-n">Name</label><input id="c-n" name="name" value="{{ old('name') }}">
        <label for="c-b">Business name</label><input id="c-b" name="business_name" value="{{ old('business_name') }}">
        <button class="a-btn sm">Add</button>
    </form>
</details>
@endif

<form class="a-card a-filters" method="get" action="/admin/customers">
    <select name="product" aria-label="Product">
        <option value="">Any product</option>
        @foreach ($P as $k => $l)<option value="{{ $k }}" @selected(request('product') === $k)>{{ $l }}</option>@endforeach
    </select>
    <input name="q" value="{{ request('q') }}" placeholder="Name, business, phone or email" aria-label="Search">
    <button class="a-btn sm">Filter</button>
</form>

@forelse ($customers as $c)
    <section class="a-card">
        <div class="a-head"><a href="/admin/customers/{{ $c->id }}"><strong>{{ $c->name ?: 'No name yet' }}</strong></a>
            @if ($c->blocked)<span class="a-chip off">On hold</span>@endif
            <span class="a-chip">{{ $c->products_count }} {{ $c->products_count === 1 ? 'product' : 'products' }}</span>
        </div>
        <p class="small muted mb-0">{{ $c->business_name ? $c->business_name.' · ' : '' }}{{ \App\Support\Phone::pretty($c->phone) }}{{ $c->email ? ' · '.$c->email : '' }} · from {{ $c->source }} · {{ $c->last_login_at ? 'signed in '.$c->last_login_at->timezone('Africa/Dar_es_Salaam')->format('d M Y') : 'never signed in' }}</p>
    </section>
@empty
    <div class="a-card"><p class="muted">No customers in this list yet.</p></div>
@endforelse
{{ $customers->links('admin.pages') }}
@endsection
