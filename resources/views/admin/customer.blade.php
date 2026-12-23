@extends('admin.layout')
@section('title', 'Customer')
@section('content')
@php
    $canEdit = \App\Support\Access::can('customers', 'edit');
    $P = \App\Models\CustomerProduct::PRODUCTS;
    $S = \App\Models\CustomerProduct::STATUSES;
    $tz = 'Africa/Dar_es_Salaam';
@endphp
<div class="a-head"><h1>{{ $c->name ?: 'No name yet' }}</h1>
    @if ($c->blocked)<span class="a-chip off">On hold</span>@endif
    <a class="a-link small" href="/admin/customers">All customers</a>
</div>
<p class="muted">{{ $c->business_name ? $c->business_name.' · ' : '' }}{{ \App\Support\Phone::pretty($c->phone) }}{{ $c->email ? ' · '.$c->email : '' }} · account #{{ $c->id }} from {{ $c->source }}, {{ $c->created_at->timezone($tz)->format('d M Y') }} · {{ $c->last_login_at ? 'last sign-in '.$c->last_login_at->timezone($tz)->format('d M Y H:i') : 'never signed in' }} · {{ $c->hasPassword() ? 'has a password' : 'SMS code only' }}</p>

<section class="a-card">
    <h2>Products</h2>
    @forelse ($products as $p)
        @php $st = $p->currentStatus(); @endphp
        <div class="a-card">
            <div class="a-head"><strong>{{ $p->productName() }}</strong>
                <span class="a-chip {{ in_array($st, ['active', 'trial']) ? 'ok' : 'off' }}">{{ $st }}</span>
                <span class="a-chip">linked by {{ $p->linked_by }}</span>
            </div>
            <p class="small muted mb-0">{{ $p->label ? $p->label.' · ' : '' }}ref {{ $p->external_ref }}{{ $p->plan ? ' · '.$p->plan : '' }}{{ $p->expires_at ? ' · until '.$p->expires_at->timezone($tz)->format('d M Y') : '' }}{{ $p->reported_at ? ' · last report '.$p->reported_at->timezone($tz)->format('d M Y H:i') : '' }}</p>
            @if ($p->open_url)<p class="small mb-0"><a href="{{ $p->open_url }}" rel="noopener" target="_blank">{{ $p->open_url }}</a></p>@endif
            @if ($canEdit)
                <details class="mt"><summary class="small">Change</summary>
                    <form method="post" action="/admin/customers/{{ $c->id }}/links/{{ $p->id }}" class="mt">@csrf
                        <label>Name there</label><input name="label" value="{{ $p->label }}">
                        <label>Plan</label><input name="plan" value="{{ $p->plan }}">
                        <label>Status</label><select name="status">@foreach ($S as $s)<option @selected($p->status === $s)>{{ $s }}</option>@endforeach</select>
                        <label>Until</label><input type="date" name="expires_at" value="{{ $p->expires_at?->timezone($tz)->format('Y-m-d') }}">
                        <label>"Open" address (https://)</label><input name="open_url" value="{{ $p->open_url }}">
                        <button class="a-btn sm">Save</button>
                    </form>
                    <form method="post" action="/admin/customers/{{ $c->id }}/links/{{ $p->id }}/delete" class="mt" data-confirm="Unlink {{ $p->productName() }} from this customer?">@csrf<button class="a-link small">Unlink</button></form>
                </details>
            @endif
        </div>
    @empty
        <p class="muted">No product linked yet. Apps link their owners by phone when they report; you can also link one below.</p>
    @endforelse

    @if ($canEdit)
    <details class="mt"><summary>Link a product</summary>
        <form method="post" action="/admin/customers/{{ $c->id }}/links" class="mt">@csrf
            <label>Product</label><select name="product_key" required>@foreach ($P as $k => $l)<option value="{{ $k }}" @selected(old('product_key') === $k)>{{ $l }}</option>@endforeach</select>
            <label>Account id in that product (shop id, licence key, username...)</label><input name="external_ref" required value="{{ old('external_ref') }}">
            <label>Name there (shop, pharmacy...)</label><input name="label" value="{{ old('label') }}">
            <label>Plan</label><input name="plan" value="{{ old('plan') }}">
            <label>Status</label><select name="status">@foreach ($S as $s)<option @selected(old('status', 'active') === $s)>{{ $s }}</option>@endforeach</select>
            <label>Until</label><input type="date" name="expires_at" value="{{ old('expires_at') }}">
            <label>"Open" address (https://)</label><input name="open_url" value="{{ old('open_url') }}" placeholder="https://rehopos.com/login">
            <button class="a-btn sm">Link</button>
        </form>
    </details>
    @endif
</section>

@if ($canEdit)
<section class="a-card">
    <h2>Details</h2>
    <form method="post" action="/admin/customers/{{ $c->id }}">@csrf
        <label for="d-p">Phone (the account)</label><input id="d-p" name="phone" value="{{ old('phone', $c->phone) }}" required>
        <label for="d-n">Name</label><input id="d-n" name="name" value="{{ old('name', $c->name) }}">
        <label for="d-b">Business name</label><input id="d-b" name="business_name" value="{{ old('business_name', $c->business_name) }}">
        <label for="d-e">Email</label><input id="d-e" name="email" type="email" value="{{ old('email', $c->email) }}">
        <label for="d-l">Language</label><select id="d-l" name="lang"><option value="sw" @selected($c->lang === 'sw')>Swahili</option><option value="en" @selected($c->lang === 'en')>English</option></select>
        <label for="d-x">Staff notes (the customer never sees these)</label><textarea id="d-x" name="notes" rows="3">{{ old('notes', $c->notes) }}</textarea>
        <button class="a-btn sm">Save</button>
    </form>
    <form method="post" action="/admin/customers/{{ $c->id }}/hold" class="mt" data-confirm="{{ $c->blocked ? 'Let this customer sign in again?' : 'Put this account on hold? The customer cannot sign in, and apps signed in with it are signed out.' }}">@csrf
        <button class="a-btn sm ghost">{{ $c->blocked ? 'Release the account' : 'Put on hold' }}</button>
    </form>
</section>
@elseif ($c->notes)
<section class="a-card"><h2>Staff notes</h2><p style="white-space:pre-line">{{ $c->notes }}</p></section>
@endif

@if ($log->isNotEmpty())
<section class="a-card">
    <h2>History</h2>
    @foreach ($log as $l)
        <div class="a-row"><span>{{ $l->action }}</span><span class="muted small">{{ $l->created_at->timezone($tz)->format('d M Y H:i') }}</span></div>
    @endforeach
</section>
@endif
@endsection
