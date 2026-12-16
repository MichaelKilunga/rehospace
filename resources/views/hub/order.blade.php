<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; $tz = 'Africa/Dar_es_Salaam'; @endphp
<section class="page-hero">
    <div class="container">
        <span class="hub-tag hub-tag-light">{{ \App\Models\ClientOrder::KINDS[$o->kind][$sw ? 0 : 1] ?? '' }} · {{ $o->number() }}</span>
        <h1>{{ $o->title }}</h1>
        <p class="lead mt-3">{{ $o->client_name }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:560px">
        <div class="hub-dl" id="opay" data-url="/order/{{ $o->pay_token }}/status" data-wait="{{ $payment && $o->status === 'sent' ? 1 : 0 }}">
            @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            @if ($o->details)<p style="white-space:pre-line">{{ $o->details }}</p>@endif
            <p class="fs-3 fw-bold mb-1">{{ \App\Models\StoreProduct::money($o->amount_tzs) }}</p>
            @if (in_array($o->status, ['paid', 'delivered'], true))
                <p class="fs-5 text-success"><i class="fas fa-check-circle me-2"></i>{{ $sw ? 'Imelipwa. Asante!' : 'Paid. Thank you!' }}</p>
                @if ($receipt)<p class="small text-muted">{{ $sw ? 'Risiti' : 'Receipt' }}: {{ $receipt->reference }} · {{ $receipt->completed_at?->timezone($tz)->format('d/m/Y H:i') }}</p>@endif
                @if ($o->renews_on)<p class="small">{{ $sw ? 'Huduma hii ni hadi '.$o->renews_on->format('d/m/Y').'.' : 'This contract runs until '.$o->renews_on->format('d/m/Y').'.' }}</p>@endif
            @elseif ($o->status !== 'sent')
                <p>{{ $sw ? 'Link hii haitumiki tena.' : 'This link can no longer be used.' }}</p>
            @else
                <p class="small text-muted">{{ $sw ? 'Unalipa RehoSpace moja kwa moja. Usimkabidhi mtu yeyote pesa mkononi.' : 'You pay RehoSpace directly. Do not hand cash to anyone.' }}</p>
                @if ($payment)
                    <p class="fs-5"><span class="spinner-border spinner-border-sm me-2"></span>{{ $sw ? 'Angalia simu yako na uweke PIN. Ukurasa huu utabadilika wenyewe.' : 'Check your phone and enter your PIN. This page updates by itself.' }}</p>
                @endif
                @if ($payReady)
                    <form method="POST" action="{{ $b }}/order/{{ $o->pay_token }}" class="hub-form">@csrf
                        <label class="form-label fw-semibold" for="op">{{ $sw ? 'Namba itakayolipa (M-Pesa, Mixx by Yas, Airtel Money, Halopesa)' : 'Number that pays (M-Pesa, Mixx by Yas, Airtel Money, Halopesa)' }}</label>
                        <input id="op" name="phone" type="tel" inputmode="tel" class="form-control mb-2" value="{{ old('phone', '0'.substr($o->phone, -9)) }}" required>
                        @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                        <button class="btn btn-brand btn-lg w-100"><i class="fas fa-mobile-alt me-2"></i>{{ $payment ? ($sw ? 'Tuma ombi tena' : 'Send the prompt again') : ($sw ? 'Lipa kwa simu' : 'Pay by phone') }}</button>
                    </form>
                @endif
            @endif
            <p class="mt-3 mb-0"><a class="btn btn-whatsapp" href="https://wa.me/255745814072?text={{ rawurlencode(($sw ? 'Habari, kuhusu malipo ' : 'Hello, about payment ').$o->number()) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-2"></i>{{ $sw ? 'Uliza WhatsApp' : 'Ask on WhatsApp' }}</a></p>
        </div>
    </div>
</section>
<script>
(function () {
    var box = document.getElementById('opay'), tries = 0;
    if (!box || box.dataset.wait !== '1') return;
    function tick() {
        tries++;
        fetch(box.dataset.url, {headers: {'Accept': 'application/json'}}).then(function (r) { return r.json(); }).then(function (d) {
            if (d.paid || (d.status && d.status !== 'pending')) { location.reload(); return; }
            if (tries < 60) setTimeout(tick, 5000);
        }).catch(function () { if (tries < 60) setTimeout(tick, 8000); });
    }
    setTimeout(tick, 4000);
})();
</script>
