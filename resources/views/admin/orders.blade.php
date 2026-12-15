@extends('admin.layout')
@section('title', 'Client orders')
@section('content')
<div class="a-head"><h1>Client orders</h1>@if ($canEdit)<a class="a-btn sm" href="/admin/orders/new"><i class="fas fa-plus"></i> New order</a>@endif</div>
@if (! $on)<div class="a-alert warn">Client orders are switched off: payment links do not open and support renewals are not sent. Turn on "Client orders" on the Home page before you send the first link.</div>@endif
@if (! $payReady)<div class="a-alert warn">Phone payments are not set up: add the Snippe key on the <a href="/admin/payments">Payments</a> page. You can still mark orders as paid by hand.</div>@endif
<p class="muted small">Hardware kits, setup and data transfer, support contracts and projects. The client gets a personal link by SMS and pays RehoSpace by phone.</p>
<nav class="a-pills">
    <a href="/admin/orders" @class(['on' => ! $status])>All {{ $counts->sum() }}</a>
    @foreach (\App\Models\ClientOrder::STATUSES as $k => $v)<a href="/admin/orders?status={{ $k }}" @class(['on' => $status === $k])>{{ $v }} {{ $counts[$k] ?? 0 }}</a>@endforeach
</nav>
@forelse ($orders as $o)
    <a class="a-card a-row a-rowlink" href="/admin/orders/{{ $o->id }}">
        <span><strong>{{ $o->title }}</strong><small class="muted">{{ $o->number() }} · {{ $o->client_name }} · {{ \App\Models\StoreProduct::money($o->amount_tzs) }}{{ $o->agent ? ' · agent '.$o->agent->code : '' }}{{ $o->renews_on ? ' · until '.$o->renews_on->format('d M Y') : '' }}</small></span>
        <span class="a-chip {{ ['paid' => 'warn', 'delivered' => 'ok', 'cancelled' => 'off', 'refunded' => 'off'][$o->status] ?? '' }}">{{ \App\Models\ClientOrder::STATUSES[$o->status] }}</span>
    </a>
@empty
    <div class="a-card"><p class="muted">No orders in this list.</p></div>
@endforelse
{{ $orders->links('admin.pages') }}

<h2 id="kits">Hardware kits</h2>
<p class="muted small">Shown at /kits without prices{{ $kitsOn ? '' : ' (the "Hardware kits" switch is off, so the page is hidden)' }}. People ask for the price and arrive in Leads. Stock goes down by one when an order for the kit is paid.</p>
@foreach ($kits as $k)
    <details class="a-card"><summary><strong>{{ $k->title_en }}</strong> <span class="muted small">{{ \App\Models\StoreProduct::money($k->price_tzs) }} · {{ $k->stock === null ? 'stock not counted' : $k->stock.' in stock' }} · {{ $k->active ? 'shown' : 'hidden' }}</span></summary>
        @if ($canEdit)<form method="post" action="/admin/orders/kits/{{ $k->id }}" class="mt">@csrf @include('admin.kit-fields', ['k' => $k])<button class="a-btn sm mt">Save kit</button></form>@endif</details>
@endforeach
@if ($canEdit)
    <details class="a-card" @if ($errors->any()) open @endif><summary><strong>New kit</strong></summary><form method="post" action="/admin/orders/kits" class="mt">@csrf @include('admin.kit-fields', ['k' => new \App\Models\Kit(['price_tzs' => 0])])<button class="a-btn sm mt">Save kit</button></form></details>
@endif
@endsection
