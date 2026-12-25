<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $label = $sw
        ? ['trial' => 'Majaribio', 'active' => 'Inatumika', 'expired' => 'Muda umeisha', 'suspended' => 'Imesimamishwa', 'cancelled' => 'Imesitishwa']
        : ['trial' => 'Trial', 'active' => 'Active', 'expired' => 'Expired', 'suspended' => 'On hold', 'cancelled' => 'Cancelled'];
    $colour = ['trial' => 'info', 'active' => 'success', 'expired' => 'danger', 'suspended' => 'warning', 'cancelled' => 'secondary'];
@endphp
<section class="page-hero">
    <div class="container">
        <h1>{{ $customer->name ? ($sw ? 'Habari, '.$customer->name : 'Hello, '.$customer->name) : ($sw ? 'Karibu RehoSpace!' : 'Welcome to RehoSpace!') }}</h1>
        <p class="lead mt-3">{{ $customer->business_name ? $customer->business_name.' · ' : '' }}{{ \App\Support\Phone::pretty($customer->phone) }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:760px">
        @if (session('status'))<div class="alert alert-info">{{ session('status') }}</div>@endif
        @if (! $customer->name)
            <div class="hub-dl mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <div class="fw-bold">{{ $sw ? 'Umeingia kwa namba yako ya simu.' : 'You are in with your phone number.' }}</div>
                    <div class="text-muted small">{{ $sw ? 'Hiyo inatosha kuanza. Ongeza jina lako ukipenda, au huduma itakuomba ikihitaji.' : 'That is enough to start. Add your name when you like, or a service will ask if it needs it.' }}</div>
                </div>
                <a class="btn btn-outline-brand" href="{{ $b }}/account/details">{{ $sw ? 'Ongeza jina' : 'Add my name' }}</a>
            </div>
        @endif
        <h2 class="h4 mb-3">{{ $sw ? 'Mifumo yangu' : 'My systems' }}</h2>
        @forelse ($products as $p)
            @php $st = $p->currentStatus(); @endphp
            <div class="hub-dl mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-bold fs-5">{{ $p->productName() }}</div>
                        @if ($p->label)<div class="text-muted">{{ $p->label }}</div>@endif
                        <div class="small mt-1">
                            <span class="badge text-bg-{{ $colour[$st] ?? 'secondary' }}">{{ $label[$st] ?? $st }}</span>
                            @if ($p->plan)<span class="ms-1">{{ $p->plan }}</span>@endif
                            @if ($p->expires_at)<span class="ms-1 {{ $p->endsSoon() ? 'text-danger fw-semibold' : 'text-muted' }}">· {{ $sw ? 'hadi' : 'until' }} {{ $p->expires_at->timezone('Africa/Dar_es_Salaam')->format('d/m/Y') }}</span>@endif
                        </div>
                        @php $m = $p->meta ?? []; @endphp
                        @if (! empty($m['computers']) || isset($m['sms_balance']) || ! empty($m['shops']))
                            <div class="small text-muted mt-1">
                                @if (! empty($m['shops']) && $m['shops'] > 1)<span class="me-2"><i class="fas fa-store me-1"></i>{{ $sw ? 'Maduka '.$m['shops'] : $m['shops'].' shops' }}</span>@endif
                                @if (! empty($m['computers']))<span class="me-2"><i class="fas fa-desktop me-1"></i>{{ $sw ? 'Kompyuta '.$m['computers'] : $m['computers'].' '.($m['computers'] == 1 ? 'computer' : 'computers') }}</span>@endif
                                @if (isset($m['sms_balance']))<span class="me-2"><i class="fas fa-comment-sms me-1"></i>{{ $sw ? 'SMS '.number_format((int) $m['sms_balance']) : number_format((int) $m['sms_balance']).' SMS' }}</span>@endif
                            </div>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if (($st === 'expired' || $p->endsSoon()) && $p->renewUrl())
                            <a class="btn btn-warning btn-lg fw-semibold" href="{{ $p->renewUrl() }}" rel="noopener">{{ $sw ? 'Lipia' : 'Renew' }}</a>
                        @endif
                        @if ($p->open_url)
                            <a class="btn btn-brand btn-lg" href="{{ $p->open_url }}" rel="noopener">{{ $sw ? 'Fungua' : 'Open' }}</a>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="hub-dl mb-3">
                <p class="mb-0">{{ $sw
                    ? 'Bado hatujaunganisha mifumo yako hapa. Ukiwa unatumia RehoPOS, PillPointOne au PushSMS, tutaiunganisha kwa namba hii ya simu, au tupigie tukusaidie.'
                    : 'We have not linked your systems here yet. If you use RehoPOS, PillPointOne or PushSMS, we link them by this phone number, or call us and we will help.' }}</p>
            </div>
        @endforelse

        @if (\App\Models\Setting::enabled('workspace') && ! $products->contains('product_key', 'workspace'))
            {{-- RehoSpace Workspace (phase 2W): the way in before the customer has connected anything. --}}
            <div class="hub-dl mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-bold fs-5"><i class="fab fa-tiktok me-1"></i>RehoSpace Workspace</div>
                        <div class="text-muted">{{ $sw ? 'Panga video za TikTok yako zichapishwe zenyewe kwa wakati unaochagua.' : 'Schedule your TikTok videos to post by themselves at the time you choose.' }}</div>
                    </div>
                    <a class="btn btn-brand btn-lg" href="{{ $b }}/account/workspace">{{ $sw ? 'Anza' : 'Start' }}</a>
                </div>
            </div>
        @endif

        @foreach ($offers ?? [] as $o)
            {{-- Phase 4: a suggestion from a cross-sell rule. One tap opens the product; "Ficha" hides it for good. --}}
            <div class="hub-dl mb-3" style="border-left:4px solid #3B1D6E">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="small text-muted">{{ \App\Models\CustomerProduct::PRODUCTS[$o->product_key] ?? $o->product_key }}</div>
                        <div class="fw-bold fs-5">{{ $o->headline($sw) }}</div>
                        @if ($o->body($sw))<div class="text-muted">{{ $o->body($sw) }}</div>@endif
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <form method="POST" action="{{ $b }}/account/offers/{{ $o->id }}/go">@csrf<button class="btn btn-brand btn-lg" type="submit">{{ $o->trial ? ($sw ? 'Jaribu bure siku 7' : 'Try free for 7 days') : ($sw ? 'Angalia' : 'Have a look') }}</button></form>
                        <form method="POST" action="{{ $b }}/account/offers/{{ $o->id }}/hide">@csrf<button class="btn btn-link btn-sm text-muted p-0" type="submit">{{ $sw ? 'Ficha' : 'Hide' }}</button></form>
                    </div>
                </div>
            </div>
        @endforeach

        @if (($bundles ?? collect())->isNotEmpty())
            <h2 class="h5 mt-4 mb-2">{{ $sw ? 'Vifurushi vya punguzo' : 'Bundles with a discount' }}</h2>
            <div class="row g-2 mb-3">
                @foreach ($bundles as $x)
                    <div class="col-md-6">
                        <div class="hub-dl h-100">
                            <div class="d-flex justify-content-between gap-2">
                                <div class="fw-bold">{{ $x->name($sw) }}</div>
                                @if ($x->discount_percent > 0)<span class="badge text-bg-success align-self-start">{{ $sw ? 'Punguzo' : 'Save' }} {{ rtrim(rtrim(number_format($x->discount_percent, 2), '0'), '.') }}%</span>@endif
                            </div>
                            <div class="small text-muted">{{ $x->productNames() }}</div>
                            @if ($x->note($sw))<div class="small">{{ $x->note($sw) }}</div>@endif
                            <form method="POST" action="{{ $b }}/account/bundles/{{ $x->id }}" class="mt-2">@csrf<button class="btn btn-outline-brand btn-sm" type="submit">{{ $sw ? 'Nataka hiki' : 'I want this' }}</button></form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if (! empty($invite))
            @php $link = url(($b ?: '').'/account').'?ref='.$invite['code']; $msg = ($sw ? 'Ninatumia RehoSpace kwa biashara yangu. Jaribu nawe: ' : 'I use RehoSpace for my business. Try it too: ').$link; @endphp
            <div class="hub-dl mb-3">
                <div class="fw-bold">{{ $sw ? 'Mlete rafiki mwenye biashara' : 'Bring a business friend' }}</div>
                <div class="text-muted small">{{ $invite['credits'] > 0
                    ? ($sw ? 'Akianza kulipia mfumo wowote wa RehoSpace, unapata SMS '.number_format($invite['credits']).' bure.' : 'When they start paying for any RehoSpace system, you get '.number_format($invite['credits']).' free SMS.')
                    : ($sw ? 'Watumie kiungo chako.' : 'Send them your link.') }}</div>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <a class="btn btn-success btn-sm" href="https://wa.me/?text={{ rawurlencode($msg) }}" rel="noopener"><i class="fab fa-whatsapp me-1"></i>WhatsApp</a>
                    <a class="btn btn-outline-secondary btn-sm" href="sms:?body={{ rawurlencode($msg) }}"><i class="fas fa-comment-sms me-1"></i>SMS</a>
                    <code class="align-self-center small">{{ $link }}</code>
                </div>
            </div>
        @endif

        @if ($more)
            <div class="d-flex justify-content-between align-items-center mt-4 mb-2">
                <h2 class="h5 mb-0">{{ $sw ? 'Zaidi kutoka RehoSpace' : 'More from RehoSpace' }}</h2>
                <form method="POST" action="{{ $b }}/account/more">@csrf<button class="btn btn-link btn-sm text-muted p-0" type="submit">{{ $sw ? 'Ficha' : 'Hide' }}</button></form>
            </div>
            <div class="row g-2 mb-3">
                @foreach ($more as $key => $m)
                    <div class="col-md-6">
                        <a class="hub-dl d-block h-100 text-decoration-none" href="{{ $m[3] }}" rel="noopener">
                            <div class="fw-bold">{{ \App\Models\CustomerProduct::PRODUCTS[$key] }}</div>
                            <div class="small text-muted">{{ $sw ? $m[1] : $m[2] }}</div>
                        </a>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($news->isNotEmpty())
            <h2 class="h5 mt-4 mb-2">{{ $sw ? 'Habari na mafunzo' : 'News and tips' }}</h2>
            @foreach ($news as $n)
                <a class="hub-dl d-block mb-2 text-decoration-none" href="{{ $n->pageUrl() }}"><span class="fw-semibold">{{ $n->title }}</span></a>
            @endforeach
        @endif

        <div class="d-flex flex-wrap gap-2 mt-4">
            <a class="btn btn-outline-brand" href="{{ $b }}/account/details"><i class="fas fa-user-pen me-1"></i>{{ $sw ? 'Taarifa zangu' : 'My details' }}</a>
            @if (\App\Support\SitePage::signinOn())<a class="btn btn-outline-brand" href="{{ $b }}/familia"><i class="fas fa-people-roof me-1"></i>{{ $sw ? 'Familia: maktaba na mafunzo' : 'Familia: library and lessons' }}</a>@endif
            <form method="POST" action="{{ $b }}/account/signout">@csrf<button class="btn btn-outline-secondary" type="submit"><i class="fas fa-right-from-bracket me-1"></i>{{ $sw ? 'Toka' : 'Sign out' }}</button></form>
        </div>
    </div>
</section>
