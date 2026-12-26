@extends('admin.layout')
@section('title', 'Offers')
@section('content')
@php
    $canEdit = \App\Support\Access::can('offers', 'edit');
    $sw = fn ($k) => \App\Models\Setting::enabled($k) ? 'ON' : 'OFF';
@endphp
<div class="a-head"><h1>Offers and cross-selling</h1></div>
<div class="a-note mb">Switches (Home page): Offers <strong>{{ $sw('offers') }}</strong> · Bundles <strong>{{ $sw('bundles') }}</strong> · Referrals <strong>{{ $sw('account_referrals') }}</strong> · Offer SMS <strong>{{ $sw('offer_sms') }}</strong>. Customers see nothing while a switch is off.</div>
@if (session('status'))<div class="a-alert">{{ session('status') }}</div>@endif
@foreach ($errors->all() as $e)<p class="a-err">{{ $e }}</p>@endforeach

@php
    $offerForm = function (?\App\Models\Offer $o) use ($products) {
        return view('admin.partials.offer-form', ['o' => $o, 'products' => $products])->render();
    };
@endphp

<section class="a-card"><h2>Offers (rules)</h2>
    <p class="muted small">An offer shows on the account page of customers who use one of "Uses" (empty = anyone), do not have the suggested product yet, and, if set, whose product reports at least "Minimum" of a number (e.g. receipts_month 50). At most 2 show at a time; each customer can hide each one.</p>
    @forelse ($offers as $o)
        <details class="a-row-block mt">
            <summary><strong>{{ $o->name }}</strong> → {{ $products[$o->product_key] ?? $o->product_key }}
                <span class="muted small">· {{ $o->active ? 'live' : 'off' }} · matches {{ number_format($audience[$o->id] ?? 0) }} · taps {{ $sent[$o->id]['tap'] ?? 0 }} · SMS {{ $sent[$o->id]['sms'] ?? 0 }} · calls {{ $sent[$o->id]['call'] ?? 0 }}</span>
                · <a href="/admin/offers/{{ $o->id }}">call list</a></summary>
            @if ($canEdit){!! $offerForm($o) !!}@endif
        </details>
    @empty
        <p class="muted">No offers yet.</p>
    @endforelse
    @if ($canEdit)<details class="mt"><summary><strong>New offer</strong></summary>{!! $offerForm(null) !!}</details>@endif
</section>

<section class="a-card" id="bundles"><h2>Bundles</h2>
    <p class="muted small">Products together with a discount. Shown to customers who do not have all of them yet. "I want this" puts them on the Leads list to be called.</p>
    @foreach ($bundles as $x)
        <details class="mt"><summary><strong>{{ $x->name_sw }}</strong> <span class="muted small">{{ $x->productNames() }} · {{ rtrim(rtrim(number_format($x->discount_percent, 2), '0'), '.') }}% off · {{ $x->active ? 'live' : 'off' }}</span></summary>
            @if ($canEdit)@include('admin.partials.bundle-form', ['x' => $x])@endif
        </details>
    @endforeach
    @if ($canEdit)<details class="mt"><summary><strong>New bundle</strong></summary>@include('admin.partials.bundle-form', ['x' => null])</details>@endif
</section>

<section class="a-card" id="referrals"><h2>Referrals</h2>
    @if ($canEdit)
    <form method="post" action="/admin/referrals/credits" class="a-inline">@csrf
        <label>SMS earned when the business they bring starts paying <input name="credits" type="number" min="0" max="100000" value="{{ $credits }}"></label>
        <button class="a-btn sm">Save</button>
    </form>
    <p class="muted small">0 = no reward (the invite card still shows). Earned SMS are added by hand in PushSMS, then marked given here; the customer gets a thank-you SMS.</p>
    @endif
    @forelse ($referrals as $r)
        <div class="a-row"><span><strong>{{ $r->referrer?->displayName() }}</strong> brought {{ $r->referred?->displayName() }}
            <br><small class="muted">{{ $r->referrer?->phone }} · {{ $r->status }}{{ $r->credits ? ' · '.number_format($r->credits).' SMS' : '' }}{{ $r->product_key ? ' · paid for '.($products[$r->product_key] ?? $r->product_key) : '' }}</small></span>
            @if ($canEdit && $r->status === 'earned')<form method="post" action="/admin/referrals/{{ $r->id }}/given" data-confirm="Did you add {{ number_format($r->credits) }} SMS to their PushSMS account? They will get a thank-you SMS.">@csrf<button class="a-btn sm">Mark given</button></form>@endif
        </div>
    @empty
        <p class="muted">No referrals yet.</p>
    @endforelse
</section>
@endsection
