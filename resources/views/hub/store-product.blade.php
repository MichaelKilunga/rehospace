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
                <div class="hub-aside">
                    <p class="fs-3 fw-bold mb-1">{{ $p->price_tzs > 0 ? \App\Models\StoreProduct::money($p->price_tzs) : ($sw ? 'Bure' : 'Free') }}</p>
                    @if ($p->type === 'membership' && $p->membership_days)
                        <p class="small text-muted">{{ $sw ? 'Kwa siku '.$p->membership_days : 'For '.$p->membership_days.' days' }}</p>
                    @endif
                    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

                    @if ($owns && $p->type === 'ebook')
                        <p>{{ $sw ? 'Tayari unacho kwenye maktaba yako.' : 'It is already in your library.' }}</p>
                        <a class="btn btn-brand btn-lg w-100" href="{{ $b }}/familia"><i class="fas fa-book-open me-2"></i>{{ $sw ? 'Fungua maktaba' : 'Open my library' }}</a>
                    @elseif (! $payReady)
                        <p>{{ $sw ? 'Malipo ya mtandaoni yanakuja. Kwa sasa tuandikie WhatsApp.' : 'Online payment is coming. For now, message us on WhatsApp.' }}</p>
                        <a class="btn btn-whatsapp btn-lg w-100" href="https://wa.me/255745814072?text={{ rawurlencode(($sw ? 'Habari, nataka kununua: ' : 'Hello, I want to buy: ').$p->title($sw)) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-2"></i>WhatsApp</a>
                    @elseif (! $member)
                        <p>{{ $sw ? 'Ingia kwa namba yako ya simu ili ununue. Ulichonunua kitabaki kwenye maktaba yako.' : 'Sign in with your phone number to buy. What you buy stays in your library.' }}</p>
                        <form method="POST" action="{{ $p->url($sw) }}/buy">
                            @csrf
                            <button class="btn btn-brand btn-lg w-100">{{ $sw ? 'Ingia ununue' : 'Sign in to buy' }}</button>
                        </form>
                    @elseif ($byOwner)
                        <div class="alert alert-warning mb-0">Viewing as this member: paying is turned off.</div>
                    @else
                        <form method="POST" action="{{ $p->url($sw) }}/buy" class="hub-form">
                            @csrf
                            <input type="hidden" name="ref" value="{{ $ref }}">
                            <label class="form-label fw-semibold" for="sp">{{ $sw ? 'Namba itakayolipa (M-Pesa, Tigo Pesa, Airtel Money, Halopesa)' : 'Number that pays (M-Pesa, Tigo Pesa, Airtel Money, Halopesa)' }}</label>
                            <input id="sp" name="phone" type="tel" class="form-control mb-2" inputmode="tel" value="{{ old('phone', '0'.substr($member->phone, -9)) }}" required>
                            @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                            <details class="mb-3" @if (old('coupon')) open @endif>
                                <summary class="small">{{ $sw ? 'Una kuponi?' : 'Have a coupon?' }}</summary>
                                <input name="coupon" class="form-control mt-2" value="{{ old('coupon') }}" autocapitalize="characters">
                                @error('coupon')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </details>
                            <button class="btn btn-brand btn-lg w-100"><i class="fas fa-mobile-alt me-2"></i>{{ $sw ? 'Lipa kwa simu' : 'Pay by phone' }}</button>
                            <p class="small text-muted mt-2 mb-0">{{ $sw ? 'Utapata ujumbe kwenye simu. Weka PIN yako kuthibitisha.' : 'You will get a prompt on your phone. Enter your PIN to confirm.' }}</p>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
