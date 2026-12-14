@extends('admin.layout')
@section('title', $o->reference)
@section('content')
@php $tz = 'Africa/Dar_es_Salaam'; @endphp
<p class="small"><a href="/admin/store">&larr; Store</a></p>
<div class="a-head"><h1>{{ $o->reference }}</h1><span class="a-chip">{{ ucfirst(str_replace('_', ' ', $o->status)) }}</span></div>
<section class="a-card">
    <div class="a-row"><span>Product</span><strong>{{ $o->product?->title_en }}</strong></div>
    @if ($o->access)<div class="a-row"><span>Bought</span><span>{{ $o->access === 'read' ? 'Read online' : 'Download' }}</span></div>@endif
    <div class="a-row"><span>Buyer</span><span>{{ $o->subscriber?->name ?: '—' }} · {{ \App\Support\Phone::pretty($o->subscriber?->phone ?? '') }}</span></div>
    <div class="a-row"><span>Paying number</span><span>{{ \App\Support\Phone::pretty($o->phone) }}</span></div>
    <div class="a-row"><span>Price</span><span>{{ \App\Models\StoreProduct::money($o->price_tzs) }}</span></div>
    @if ($o->discount_tzs)<div class="a-row"><span>Coupon {{ $o->coupon?->code }}</span><span>− {{ \App\Models\StoreProduct::money($o->discount_tzs) }}</span></div>@endif
    <div class="a-row"><span>To pay</span><strong>{{ \App\Models\StoreProduct::money($o->amount_tzs) }}</strong></div>
    <div class="a-row"><span>Started</span><span>{{ $o->created_at->timezone($tz)->format('d M Y H:i') }}</span></div>
    @if ($o->completed_at)<div class="a-row"><span>Paid</span><span>{{ $o->completed_at->timezone($tz)->format('d M Y H:i') }}</span></div>@endif
    @if ($o->ref)<div class="a-row"><span>Brought by post</span><span>{{ $o->ref }}</span></div>@endif
    <div class="a-row"><span>Snippe reference</span><span class="small">{{ $o->gateway_reference ?: '—' }}</span></div>
    @if ($o->refunded_at)<div class="a-row"><span>Refunded</span><span>{{ $o->refunded_at->timezone($tz)->format('d M Y') }}: {{ $o->refund_note }}</span></div>@endif
</section>
<div class="a-actions wrap">
    @if ($o->status === 'pending')
        <form method="post" action="/admin/store/orders/{{ $o->id }}/check">@csrf<button class="a-btn sm">Check payment now</button></form>
    @endif
</div>
@if ($canEdit && $o->status === 'completed')
    <details class="a-card mt"><summary><strong>Mark as refunded</strong></summary>
        <p class="small muted">Send the money back by hand first (Snippe dashboard or mobile money). This only records it and removes the item from the buyer's library.</p>
        <form method="post" action="/admin/store/orders/{{ $o->id }}/refund" data-confirm="Mark {{ $o->reference }} as refunded?">@csrf
            <label for="r-note">Note</label>
            <input id="r-note" name="note" maxlength="200" required>
            <button class="a-btn">Mark refunded</button>
        </form>
    </details>
@endif
@endsection
