@extends('admin.layout')
@section('title', $o->number())
@section('content')
@php $tz = 'Africa/Dar_es_Salaam'; $money = fn ($n) => \App\Models\StoreProduct::money((int) $n); $act = '/admin/orders/'.$o->id.'/act'; @endphp
<p class="small"><a href="/admin/orders">&larr; Client orders</a></p>
<div class="a-head"><h1>{{ $o->title }}</h1><span class="a-chip {{ ['paid' => 'warn', 'delivered' => 'ok'][$o->status] ?? '' }}">{{ \App\Models\ClientOrder::STATUSES[$o->status] }}</span></div>
<section class="a-card">
    <p><strong>{{ $money($o->amount_tzs) }}</strong> · {{ $o->number() }} · {{ \App\Models\ClientOrder::KINDS[$o->kind][1] }}</p>
    <p>{{ $o->client_name }} · <a href="tel:+{{ $o->phone }}">+{{ $o->phone }}</a></p>
    @if ($o->details)<p class="a-msg">{{ $o->details }}</p>@endif
    <p class="muted small">{{ $o->kit ? 'Kit: '.$o->kit->title_en.' · ' : '' }}{{ $o->agent ? 'Agent: '.$o->agent->code.' '.$o->agent->name().' · ' : '' }}{{ $o->partner ? 'Partner: '.$o->partner->name.' '.(float) $o->partner_percent.'% · ' : '' }}{{ $o->renew_months ? 'Renews every '.$o->renew_months.' months · ' : '' }}{{ $o->renews_on ? 'Until '.$o->renews_on->format('d M Y').' · ' : '' }}{{ $o->note }}</p>
    @if ($next)<p class="small"><a href="/admin/orders/{{ $next->id }}">Next renewal: {{ $next->number() }}</a></p>@endif
    @if ($o->status === 'sent')<p class="small">Payment link: <code>{{ $o->payUrl() }}</code></p>@endif
</section>
@if ($canEdit)
<section class="a-card"><div class="a-actions" style="flex-wrap:wrap">
    @if ($o->status === 'draft')<a class="a-btn sm ghost" href="/admin/orders/{{ $o->id }}/edit">Change</a>@endif
    @if (in_array($o->status, ['draft', 'sent'], true))
        <form method="post" action="{{ $act }}">@csrf<button class="a-btn sm" name="do" value="send">{{ $o->status === 'sent' ? 'Send the link again' : 'Send the payment link by SMS' }}</button></form>
        @if ($o->status === 'sent')<form method="post" action="{{ $act }}">@csrf<button class="a-btn sm ghost" name="do" value="draft">Back to draft</button></form>@endif
        <form method="post" action="{{ $act }}" data-confirm="Cancel this order?">@csrf<button class="a-btn sm ghost" name="do" value="cancel">Cancel order</button></form>
    @elseif ($o->status === 'paid')
        <form method="post" action="{{ $act }}" data-confirm="Has everything been handed over to the client?">@csrf<button class="a-btn sm" name="do" value="deliver">Mark as delivered</button></form>
    @endif
    @if ($owner && in_array($o->status, ['paid', 'delivered'], true))
        <form method="post" action="{{ $act }}" data-confirm="Mark as refunded? You send the money back yourself.">@csrf<button class="a-btn sm ghost" name="do" value="refund">Refunded</button></form>
    @endif
</div>
@if (in_array($o->status, ['draft', 'sent'], true))
    <details class="mt"><summary>Paid by cash or bank</summary><form method="post" action="{{ $act }}">@csrf<label for="h-n">How was it paid?</label><input id="h-n" name="note" maxlength="200" required placeholder="Cash at the office, receipt 123"><button class="a-btn sm mt" name="do" value="hand">Mark as paid</button></form></details>
@endif
</section>
@endif
@if ($payments->isNotEmpty())
<section class="a-card"><h2>Payments</h2>
    @foreach ($payments as $p)
        <div class="a-row"><span>{{ $p->reference }} · {{ $money($p->amount_tzs) }} · {{ $p->status }}<br><small class="muted">{{ $p->created_at->timezone($tz)->format('d M Y H:i') }}{{ $p->phone ? ' · '.$p->phone : '' }}{{ $p->note ? ' · '.$p->note : '' }}</small></span>
            @if ($p->status === 'pending')<form method="post" action="/admin/orders/payments/{{ $p->id }}/check">@csrf<button class="a-link">Check with Snippe</button></form>@endif</div>
    @endforeach
</section>
@endif
@if ($earnings->isNotEmpty())
<section class="a-card"><h2>Earnings from this order</h2>@foreach ($earnings as $e)<p>{{ ucfirst($e->person_type) }}: {{ $money($e->amount_tzs) }} ({{ $e->percent }}%) · {{ $e->status }}</p>@endforeach</section>
@endif
@endsection
