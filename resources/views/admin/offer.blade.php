@extends('admin.layout')
@section('title', 'Offer: call list')
@section('content')
@php $canEdit = \App\Support\Access::can('offers', 'edit'); @endphp
<div class="a-head"><h1>{{ $offer->name }}: call list</h1><a href="/admin/offers">All offers</a></div>
@if (session('status'))<div class="a-alert">{{ session('status') }}</div>@endif
@foreach ($errors->all() as $e)<p class="a-err">{{ $e }}</p>@endforeach
<p class="muted small">{{ number_format($people->count()) }} customers match this offer now. WhatsApp only for customers who agreed to WhatsApp offers on their account.</p>
@if ($canEdit && $offer->active && \App\Models\Setting::enabled('offer_sms'))
    <form method="post" action="/admin/offers/{{ $offer->id }}/sms" data-confirm="Send this offer by SMS to everyone it matches who has not said stop (up to 200 now)?">@csrf<button class="a-btn sm">Send offer SMS</button></form>
@endif
<section class="a-card">
@forelse ($people as $c)
    @php $done = $contacts[$c->id] ?? collect(); @endphp
    <div class="a-row"><span><strong>{{ $c->displayName() }}</strong><br>
        <small class="muted"><a href="tel:+{{ $c->phone }}">{{ \App\Support\Phone::pretty($c->phone) }}</a>
        · {{ $c->products->map(fn ($p) => \App\Models\CustomerProduct::PRODUCTS[$p->product_key] ?? $p->product_key)->unique()->implode(', ') }}
        @if ($c->offers_sms_off) · said stop to SMS @endif
        @foreach ($done->take(3) as $d) · {{ $d->channel }}{{ $d->result ? ': '.$d->result : '' }} ({{ $d->created_at->timezone('Africa/Dar_es_Salaam')->format('d/m') }}) @endforeach</small></span>
        @if ($canEdit)
        <span class="a-inline">
            @if ($c->whatsapp_ok)<a class="a-btn sm" href="https://wa.me/{{ $c->phone }}?text={{ rawurlencode($waText) }}" rel="noopener">WhatsApp</a>@endif
            <form method="post" action="/admin/offers/{{ $offer->id }}/contact/{{ $c->id }}" class="a-inline">@csrf
                <select name="channel"><option value="call">Called</option>@if ($c->whatsapp_ok)<option value="whatsapp">WhatsApp sent</option>@endif</select>
                <input name="result" maxlength="200" placeholder="What they said">
                <button class="a-btn sm">Save</button>
            </form>
        </span>
        @endif
    </div>
@empty
    <p class="muted">Nobody matches this offer now.</p>
@endforelse
</section>
@endsection
