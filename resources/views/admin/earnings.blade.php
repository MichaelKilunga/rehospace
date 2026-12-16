{{-- Earnings and payouts of one agent or partner. Needs $type, $personId, $earnings, $owed, $canEdit. --}}
<section class="a-card"><h2>Earnings</h2>
    <p>Owed now: <strong>{{ \App\Models\StoreProduct::money($owed) }}</strong></p>
    @if ($canEdit && $owed > 0)
        <form method="post" action="/admin/payouts/{{ $type }}/{{ $personId }}" data-confirm="Have you already sent {{ \App\Models\StoreProduct::money($owed) }}? This only records it.">@csrf
            <input type="hidden" name="total" value="{{ $owed }}">
            <label for="po-n">After you send the money: how was it sent?</label><input id="po-n" name="note" maxlength="200" required placeholder="M-Pesa, reference ABC123">
            <button class="a-btn sm mt">Record the payout</button>
        </form>
    @endif
    @forelse ($earnings as $e)
        <div class="a-row"><span>@if ($e->client_order_id)<a href="/admin/orders/{{ $e->client_order_id }}">{{ $e->title() }}</a>@else{{ $e->title() }}@endif<br><small class="muted">{{ $e->percent }}% of {{ \App\Models\StoreProduct::money($e->base_tzs) }} · {{ $e->created_at->format('d M Y') }}{{ $e->paid_note ? ' · '.$e->paid_note : '' }}</small></span>
            <span>{{ \App\Models\StoreProduct::money($e->amount_tzs) }} <span class="a-chip {{ ['paid' => 'ok', 'owed' => 'warn'][$e->status] ?? 'off' }}">{{ $e->status }}</span></span></div>
    @empty
        <p class="muted">Nothing earned yet.</p>
    @endforelse
</section>
