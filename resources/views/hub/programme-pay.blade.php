<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; $tz = 'Africa/Dar_es_Salaam'; @endphp
<section class="page-hero">
    <div class="container">
        <span class="hub-tag hub-tag-light">{{ $p->typeLabel($sw) }}</span>
        <h1>{{ $p->title($sw) }}</h1>
        <p class="lead mt-3">{{ $a->name }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:560px">
        <div class="hub-dl" id="ppay" data-url="/programmes/pay/{{ $a->pay_token }}/status" data-wait="{{ $payment ? 1 : 0 }}">
            @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            @if ($a->status === 'admitted')
                <p class="fs-5 text-success"><i class="fas fa-check-circle me-2"></i>{{ $sw ? 'Nafasi yako imethibitishwa. Karibu!' : 'Your place is confirmed. Welcome!' }}</p>
                @if ($sw ? $p->joining_sw : $p->joining_en)<p>{{ $sw ? $p->joining_sw : $p->joining_en }}</p>@endif
            @elseif ($a->status !== 'accepted' || ($a->pay_until && $a->pay_until->isPast()))
                <p>{{ $sw ? 'Link hii haitumiki tena.' : 'This link can no longer be used.' }}</p>
                <a class="btn btn-whatsapp" href="https://wa.me/255745814072?text={{ rawurlencode(($sw ? 'Habari, kuhusu nafasi yangu ' : 'Hello, about my place in ').$p->title($sw)) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-2"></i>WhatsApp</a>
            @else
                <p class="fs-3 fw-bold mb-1">{{ \App\Models\StoreProduct::money((int) $a->fee_tzs) }}</p>
                <p class="small text-muted">{{ $sw ? 'Lipa kabla ya '.$a->pay_until->timezone($tz)->format('d/m/Y H:i').' kuthibitisha nafasi yako.' : 'Pay before '.$a->pay_until->timezone($tz)->format('d/m/Y H:i').' to confirm your place.' }}</p>
                @if ($payment)
                    <p class="fs-5" id="ppay-text"><span class="spinner-border spinner-border-sm me-2"></span>{{ $sw ? 'Angalia simu yako na uweke PIN. Ukurasa huu utabadilika wenyewe.' : 'Check your phone and enter your PIN. This page updates by itself.' }}</p>
                @endif
                @if ($payReady)
                    <form method="POST" action="{{ $b }}/programmes/pay/{{ $a->pay_token }}" class="hub-form">@csrf
                        <label class="form-label fw-semibold" for="pp">{{ $sw ? 'Namba itakayolipa (M-Pesa, Mixx by Yas, Airtel Money, Halopesa)' : 'Number that pays (M-Pesa, Mixx by Yas, Airtel Money, Halopesa)' }}</label>
                        <input id="pp" name="phone" type="tel" inputmode="tel" class="form-control mb-2" value="{{ old('phone', $a->phone ? '0'.substr($a->phone, -9) : '') }}" required>
                        @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                        <button class="btn btn-brand btn-lg w-100"><i class="fas fa-mobile-alt me-2"></i>{{ $payment ? ($sw ? 'Tuma ombi tena' : 'Send the prompt again') : ($sw ? 'Lipa kwa simu' : 'Pay by phone') }}</button>
                    </form>
                @else
                    <a class="btn btn-whatsapp" href="https://wa.me/255745814072?text={{ rawurlencode(($sw ? 'Habari, nataka kulipia nafasi ya ' : 'Hello, I want to pay for my place in ').$p->title($sw)) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-2"></i>WhatsApp</a>
                @endif
            @endif
        </div>
    </div>
</section>
<script>
(function () {
    var box = document.getElementById('ppay'), tries = 0;
    if (!box || box.dataset.wait !== '1') return;
    function tick() {
        tries++;
        fetch(box.dataset.url, {headers: {'Accept': 'application/json'}}).then(function (r) { return r.json(); }).then(function (d) {
            if (d.admitted || (d.status && d.status !== 'pending')) { location.reload(); return; }
            if (tries < 60) setTimeout(tick, 5000);
        }).catch(function () { if (tries < 60) setTimeout(tick, 8000); });
    }
    setTimeout(tick, 4000);
})();
</script>
