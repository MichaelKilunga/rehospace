<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $b = $sw ? '/sw' : '';
    $body = $p->body($sw);
@endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item"><a href="{{ $b }}/store">{{ $sw ? 'Duka' : 'Store' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $p->title($sw) }}</li></ol></nav>
        <span class="hub-tag hub-tag-light">{{ $p->typeLabel($sw) }}</span>
        <h1>{{ $p->title($sw) }}</h1>
        @if ($p->summary($sw))<p class="lead mt-3">{{ $p->summary($sw) }}</p>@endif
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-7">
                @if ($p->coverUrl())<img class="hub-media" src="{{ $p->coverUrl() }}" alt="{{ $p->title($sw) }}">@endif
                @if ($body)<div class="hub-body">{!! \Illuminate\Support\Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>@endif
                @if ($p->sample_key)
                    <p class="mt-3"><a class="btn btn-outline-brand" href="/store/{{ $p->slug }}/sample" rel="nofollow"><i class="fas fa-eye me-2"></i>{{ $sw ? 'Soma sampuli bure' : 'Read a free sample' }}</a></p>
                @endif
            </div>
            <div class="col-lg-5">
                @php
                    $money = fn ($v) => $v > 0 ? \App\Models\StoreProduct::money($v) : ($sw ? 'Bure' : 'Free');
                    // Offers still open to this member: nothing once they can download; only the download upgrade once they can read.
                    $open = $level === 'download' ? [] : ($level === 'read' ? array_intersect_key($prices, ['download' => 1]) : $prices);
                    $paidHidden = ! $payReady && collect($open)->contains(fn ($v) => $v > 0);
                    $choices = $payReady ? $open : array_filter($open, fn ($v) => $v === 0);
                    $anyPaid = collect($choices)->contains(fn ($v) => $v > 0);
                    $first = array_key_first($choices);
                    $sel = array_key_exists((string) old('access'), $choices) ? old('access') : $first;
                @endphp
                <div class="hub-aside">
                    @if (count($prices) > 1 && ! $level)
                        @foreach ($prices as $a => $v)
                            <p class="mb-1"><span class="fw-semibold">{{ \App\Models\StoreProduct::accessLabel($a, $sw) }}:</span> {{ $money($v) }}</p>
                        @endforeach
                    @elseif ($prices && ! $level)
                        <p class="fs-3 fw-bold mb-1">{{ $money(reset($prices)) }}</p>
                    @endif
                    @if ($p->type === 'membership' && $p->membership_days)
                        <p class="small text-muted">{{ $sw ? 'Kwa siku '.$p->membership_days : 'For '.$p->membership_days.' days' }}</p>
                    @endif
                    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

                    @if ($level && $p->isEbook())
                        <p class="mt-2">{{ $sw ? 'Tayari kiko kwenye maktaba yako.' : 'It is already in your library.' }}</p>
                        <a class="btn btn-brand btn-lg w-100 mb-2" href="{{ $b }}/store/{{ $p->slug }}/read"><i class="fas fa-book-reader me-2"></i>{{ $sw ? 'Soma sasa' : 'Read now' }}</a>
                        @if ($level === 'download')
                            <a class="btn btn-outline-brand w-100" href="{{ $b }}/store/{{ $p->slug }}/download"><i class="fas fa-download me-2"></i>{{ $sw ? 'Pakua PDF' : 'Download PDF' }}</a>
                        @endif
                    @endif

                    @if ($level && $p->type === 'workbook')
                        <a class="btn btn-brand btn-lg w-100 mb-2" href="{{ $b }}/store/{{ $p->slug }}/download"><i class="fas fa-download me-2"></i>{{ $sw ? 'Pakua faili lako' : 'Download your file' }}</a>
                    @endif

                    @if ($choices)
                        @if ($level === 'read')<hr><p class="fw-semibold mb-2">{{ $sw ? 'Unataka kukipakua pia?' : 'Want to download it too?' }} {{ $money($choices['download']) }}</p>@endif
                        @if (! $member)
                            <p class="mt-2">{{ $sw ? 'Ingia kwa namba yako ya simu. Ulichopata kitabaki kwenye maktaba yako.' : 'Sign in with your phone number. What you get stays in your library.' }}</p>
                            <form method="POST" action="{{ $p->url($sw) }}/buy">
                                @csrf
                                <button class="btn btn-brand btn-lg w-100">{{ $sw ? 'Ingia uendelee' : 'Sign in to continue' }}</button>
                            </form>
                        @elseif ($byOwner)
                            <div class="alert alert-warning mb-0">Viewing as this member: paying is turned off.</div>
                        @else
                            <form method="POST" action="{{ $p->url($sw) }}/buy" class="hub-form mt-2" id="buy">
                                @csrf
                                <input type="hidden" name="ref" value="{{ $ref }}">
                                @if (count($choices) > 1)
                                    @foreach ($choices as $a => $v)
                                        <label class="hub-choice"><input type="radio" name="access" value="{{ $a }}" data-price="{{ $v }}" @checked($sel === $a)> {{ \App\Models\StoreProduct::accessLabel($a, $sw) }} · {{ $money($v) }}</label>
                                    @endforeach
                                @elseif ($first !== 'buy')
                                    <input type="hidden" name="access" value="{{ $first }}">
                                @endif
                                @if ($anyPaid)
                                    <div id="pay-fields" @if (($choices[$sel] ?? 0) === 0) hidden @endif>
                                        <label class="form-label fw-semibold mt-2" for="sp">{{ $sw ? 'Namba itakayolipa (M-Pesa, Mixx by Yas, Airtel Money, Halopesa)' : 'Number that pays (M-Pesa, Mixx by Yas, Airtel Money, Halopesa)' }}</label>
                                        <input id="sp" name="phone" type="tel" class="form-control mb-2" inputmode="tel" value="{{ old('phone', '0'.substr($member->phone, -9)) }}">
                                        @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                                        <details class="mb-3" @if (old('coupon')) open @endif>
                                            <summary class="small">{{ $sw ? 'Una kuponi?' : 'Have a coupon?' }}</summary>
                                            <input name="coupon" class="form-control mt-2" value="{{ old('coupon') }}" autocapitalize="characters">
                                            @error('coupon')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                        </details>
                                    </div>
                                @endif
                                <button class="btn btn-brand btn-lg w-100" id="buy-btn" data-pay="{{ $sw ? 'Lipa kwa simu' : 'Pay by phone' }}" data-free="{{ $sw ? 'Pata bure' : 'Get it free' }}">{{ ($choices[$sel] ?? 0) > 0 ? ($sw ? 'Lipa kwa simu' : 'Pay by phone') : ($sw ? 'Pata bure' : 'Get it free') }}</button>
                                @if ($anyPaid)<p class="small text-muted mt-2 mb-0">{{ $sw ? 'Ukilipa, utapata ujumbe kwenye simu. Weka PIN yako kuthibitisha.' : 'When you pay, you get a prompt on your phone. Enter your PIN to confirm.' }}</p>@endif
                            </form>
                            @if (count($choices) > 1)
                            <script>
                            (function () {
                                var f = document.getElementById('buy'), pay = document.getElementById('pay-fields'), btn = document.getElementById('buy-btn');
                                f.querySelectorAll('input[name=access]').forEach(function (r) {
                                    r.addEventListener('change', function () {
                                        var paid = +r.dataset.price > 0;
                                        if (pay) pay.hidden = !paid;
                                        btn.textContent = paid ? btn.dataset.pay : btn.dataset.free;
                                    });
                                });
                            })();
                            </script>
                            @endif
                        @endif
                    @endif

                    @if ($paidHidden)
                        <p class="mt-3 mb-2 small">{{ $sw ? 'Malipo ya mtandaoni yanakuja. Kwa sasa tuandikie WhatsApp.' : 'Online payment is coming. For now, message us on WhatsApp.' }}</p>
                        <a class="btn btn-whatsapp w-100" href="https://wa.me/255745814072?text={{ rawurlencode(($sw ? 'Habari, nataka kununua: ' : 'Hello, I want to buy: ').$p->title($sw)) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-2"></i>WhatsApp</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
