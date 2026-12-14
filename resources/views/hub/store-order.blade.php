<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $b = $sw ? '/sw' : '';
    $text = [
        'pending' => $sw ? 'Angalia simu yako na uweke PIN kuthibitisha malipo. Ukurasa huu utabadilika wenyewe.' : 'Check your phone and enter your PIN to confirm. This page updates by itself.',
        'completed' => $sw ? 'Malipo yamepokelewa. Asante!' : 'Payment received. Thank you!',
        'failed' => $sw ? 'Malipo hayakufanikiwa. Unaweza kujaribu tena.' : 'The payment did not go through. You can try again.',
        'expired' => $sw ? 'Muda wa kulipa umeisha. Unaweza kujaribu tena.' : 'The time to pay ran out. You can try again.',
        'amount_mismatch' => $sw ? 'Kiasi kilicholipwa hakilingani. Tutakupigia kulimaliza.' : 'The amount paid does not match. We will call you to sort it out.',
        'refunded' => $sw ? 'Malipo haya yamerudishwa.' : 'This payment was refunded.',
    ];
@endphp
<section class="page-hero">
    <div class="container">
        <h1>{{ $o->product->title($sw) }}</h1>
        <p class="lead mt-3">{{ \App\Models\StoreProduct::money($o->amount_tzs) }} · {{ $o->reference }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:560px">
        <div class="hub-dl text-center" id="order" data-status="{{ $o->status }}" data-url="/store/order/{{ $o->reference }}/status">
            <p class="fs-5" id="order-text">
                @if ($o->status === 'pending')<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>@endif
                {{ $text[$o->status] ?? $o->status }}
            </p>
            <div id="order-done" @if ($o->status !== 'completed') hidden @endif>
                <a class="btn btn-brand btn-lg w-100" href="{{ $b }}/familia"><i class="fas fa-book-open me-2"></i>{{ $sw ? 'Fungua maktaba yangu' : 'Open my library' }}</a>
            </div>
            <div id="order-retry" @if (! in_array($o->status, ['failed', 'expired'], true)) hidden @endif>
                <a class="btn btn-brand btn-lg w-100" href="{{ $o->product->url($sw) }}">{{ $sw ? 'Jaribu tena' : 'Try again' }}</a>
            </div>
            <p class="small text-muted mt-3 mb-0"><a href="https://wa.me/255745814072?text={{ rawurlencode(($sw ? 'Habari, malipo ' : 'Hello, payment ').$o->reference) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-1"></i>{{ $sw ? 'Msaada WhatsApp' : 'Help on WhatsApp' }}</a></p>
        </div>
    </div>
</section>
<script>
(function () {
    var box = document.getElementById('order');
    if (!box || box.dataset.status !== 'pending') return;
    var text = @json($text), tries = 0;
    function tick() {
        tries++;
        fetch(box.dataset.url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.status && d.status !== 'pending') {
                    document.getElementById('order-text').textContent = text[d.status] || d.status;
                    document.getElementById('order-done').hidden = d.status !== 'completed';
                    document.getElementById('order-retry').hidden = !(d.status === 'failed' || d.status === 'expired');
                    return;
                }
                if (tries < 60) setTimeout(tick, 5000);
            })
            .catch(function () { if (tries < 60) setTimeout(tick, 8000); });
    }
    setTimeout(tick, 4000);
})();
</script>
