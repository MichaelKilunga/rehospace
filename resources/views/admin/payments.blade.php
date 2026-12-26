@extends('admin.layout')
@section('title', 'Payments')
@section('content')
<h1>Payments</h1>

<section class="a-card">
    <h2><i class="fas fa-mobile-screen-button"></i> Snippe (mobile money)</h2>
    <p class="muted small">RehoSpace's own Snippe account. The learning store, Reho Academy and Programmes take payments with it, and the money goes straight to RehoSpace.</p>

    @if ($source === 'admin')
        <p><strong class="a-ok">Set up.</strong> Key saved here, ending <code>…{{ $ending }}</code>.</p>
    @elseif ($source === 'env')
        <p><strong class="a-ok">Set up</strong> in the server settings (.env), key ending <code>…{{ $ending }}</code>. A key saved below takes its place.</p>
    @else
        <div class="a-alert warn">Not set up. Until you add a key, pages show a WhatsApp button instead of "Pay".</div>
    @endif
    @if ($changed)<p class="muted small">Last change: {{ $changed->created_at->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') }}.</p>@endif

    <form method="post" action="/admin/payments/snippe" class="mt" autocomplete="off">@csrf
        <label for="snippe-key">{{ $source ? 'New API key' : 'API key' }}</label>
        <input id="snippe-key" name="api_key" type="password" autocomplete="new-password" spellcheck="false" required>
        @error('api_key')<p class="a-err">{{ $message }}</p>@enderror
        <p class="muted small">From your Snippe dashboard: API keys. It is checked with Snippe, saved encrypted and never shown again. You get an SMS whenever it changes.</p>
        <button class="a-btn mt">Save key</button>
    </form>

    @if ($source)
        <div class="a-actions mt">
            <form method="post" action="/admin/payments/snippe/test">@csrf<button class="a-btn sm ghost">Test the key</button></form>
            @if ($source === 'admin')
                <details><summary>Remove the key</summary><form method="post" action="/admin/payments/snippe/remove">@csrf<button class="a-btn sm ghost mt">Yes, remove it</button></form></details>
            @endif
        </div>
    @endif

    <p class="muted small mt">Webhook link for Snippe (optional, payments are also checked every 5 minutes): <code>{{ $webhook }}</code></p>
</section>

<h2 id="apps">Payments from our apps</h2>
@if (! $central)<div class="a-alert warn">Central payments are switched off (Home page, "Central payments"). Until you turn it on, RehoPOS, PillPointOne, PushSMS and Daycare take payments with their own Snippe setup, as before. Each app also has its own switch in its super-admin settings.</div>@endif
<p class="muted small">Subscriptions, SMS top-ups and licences paid inside our apps. The owner stays on the app's pay screen; the money comes here with the key above, and the app is told to activate. If the hub cannot be reached, the app uses its own Snippe, so owners are never stuck.</p>
@if ($stuck)<div class="a-alert warn">{{ $stuck }} {{ $stuck === 1 ? 'payment has' : 'payments have' }} ended but the app has not confirmed yet. We keep retrying; press "Check again" to retry now.</div>@endif
<div class="a-card"><strong>Paid this month:</strong>
    @forelse ($monthTotals as $app => $t)
        <span class="a-chip ok">{{ \App\Models\HubPayment::APPS[$app] ?? $app }}: {{ \App\Models\StoreProduct::money((int) $t->total) }} ({{ $t->n }})</span>
    @empty
        <span class="muted">nothing yet.</span>
    @endforelse
    @if ($monthTotals->count() > 1)<span class="a-chip">All: {{ \App\Models\StoreProduct::money((int) $monthTotals->sum('total')) }}</span>@endif
</div>
<nav class="a-pills">
    <a href="/admin/payments#apps" @class(['on' => ! request('app')])>All</a>
    @foreach (\App\Models\HubPayment::APPS as $k => $v)<a href="/admin/payments?app={{ $k }}#apps" @class(['on' => request('app') === $k])>{{ $v }}</a>@endforeach
</nav>
@forelse ($appPayments as $p)
    <div class="a-card a-row">
        <span><strong>{{ $p->appName() }} · {{ $p->kindName() }} · {{ \App\Models\StoreProduct::money($p->amount_tzs) }}</strong>
            <small class="muted">{{ $p->created_at->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') }} · {{ \App\Support\Phone::pretty($p->phone) }}{{ $p->payer_name ? ' · '.$p->payer_name : '' }}{{ $p->description ? ' · '.$p->description : '' }} · {{ $p->reference }}{{ $p->app_reference ? ' (app: '.$p->app_reference.')' : '' }}{{ $p->status !== 'pending' && ! $p->notified_at ? ' · app not told yet'.($p->notify_error ? ': '.$p->notify_error : '') : '' }}</small></span>
        <span class="a-chip {{ ['completed' => 'ok', 'pending' => 'warn', 'amount_mismatch' => 'warn'][$p->status] ?? 'off' }}">{{ ['completed' => 'Paid', 'pending' => 'Waiting', 'failed' => 'Failed', 'expired' => 'Not paid', 'amount_mismatch' => 'Paid short'][$p->status] ?? $p->status }}</span>
        @if ($p->status === 'pending' || ! $p->notified_at)
            <form method="post" action="/admin/payments/app/{{ $p->id }}/check">@csrf<button class="a-btn sm ghost">Check again</button></form>
        @endif
    </div>
@empty
    <div class="a-card"><p class="muted">No payments from the apps yet.</p></div>
@endforelse
@endsection
