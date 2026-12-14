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
@endsection
