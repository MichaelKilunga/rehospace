<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $b = $sw ? '/sw' : '';
    $money = fn ($n) => \App\Models\StoreProduct::money((int) $n);
    $lead = ['new' => $sw ? 'Tutampigia' : 'We will call', 'contacted' => $sw ? 'Tunaongea naye' : 'In talks', 'won' => $sw ? 'Amenunua' : 'Bought', 'lost' => $sw ? 'Hakununua' : 'Did not buy'];
    $pay = ['owed' => $sw ? 'Utalipwa' : 'To be paid', 'paid' => $sw ? 'Umelipwa' : 'Paid', 'void' => $sw ? 'Imefutwa' : 'Cancelled'];
@endphp
<section class="page-hero"><div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/familia">{{ $sw ? 'Akaunti yangu' : 'My account' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Wakala' : 'Agent' }}</li></ol></nav>
    <h1>{{ $a?->kind === 'customer' ? ($sw ? 'Alika, upate zawadi' : 'Bring others, get rewarded') : ($sw ? 'Wakala wa RehoSpace' : 'RehoSpace agent') }}</h1></div>
    @{{MOUNTAINS}}
</section>
<section class="section"><div class="container" style="max-width:860px">
    @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    @if (! $a)
        <div class="hub-dl"><p>{{ $sw ? 'Namba hii bado haijasajiliwa kama wakala.' : 'This number is not registered as an agent yet.' }}</p><a class="btn btn-brand" href="{{ $b }}/agents#company">{{ $sw ? 'Omba kuwa wakala' : 'Apply to be an agent' }}</a></div>
    @elseif ($a->status !== 'active')
        <div class="hub-dl"><p class="mb-0">{{ $sw ? 'Uwakala wako umesimamishwa kwa sasa. Tuandikie WhatsApp.' : 'Your agent account is paused. Message us on WhatsApp.' }}</p></div>
    @else
        <div class="hub-dl mb-4">
            <p class="mb-1">{{ $a->kind === 'customer' ? ($sw ? 'Namba yako ya kualika' : 'Your code') : ($sw ? 'Namba yako ya wakala' : 'Your agent code') }}</p><p class="fs-2 fw-bold mb-2">{{ $a->code }}</p>
            <p class="small mb-2">{{ $sw ? 'Mtumie mteja link hii. Akiomba tumpigie, anahesabika kuwa mteja wako:' : 'Send this link to a client. If they ask us to call, they count as yours:' }}<br><strong>{{ $link }}</strong></p>
            <a class="btn btn-whatsapp" href="https://wa.me/?text={{ rawurlencode(($sw ? 'Ona mifumo ya RehoSpace kwa biashara yako: ' : 'See RehoSpace systems for your business: ').$link) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-2"></i>{{ $sw ? 'Tuma WhatsApp' : 'Send on WhatsApp' }}</a>
        </div>
        <div class="hub-dl mb-4">
            <p class="fw-bold mb-1">{{ $sw ? 'Link za kujisajili' : 'Sign-up links' }}</p>
            <p class="small text-muted">{{ $sw ? 'Mteja akifungua akaunti kupitia link hizi, au akiandika namba yako ya wakala anapojisajili, anahesabika kuwa mteja wako.' : 'A client who opens an account through these links, or types your agent code when signing up, counts as yours.' }}</p>
            @foreach (\App\Models\AgentSale::PRODUCTS as $p)
                @php $u = $p[1].'?agent='.$a->code; @endphp
                <div class="d-flex justify-content-between align-items-center border-top py-2"><span><strong>{{ $p[0] }}</strong><br><small class="text-break">{{ preg_replace('#^https://#', '', $u) }}</small></span>
                    <a class="btn btn-whatsapp btn-sm ms-2" href="https://wa.me/?text={{ rawurlencode(($sw ? 'Fungua akaunti yako ya '.$p[0].' hapa: ' : 'Open your '.$p[0].' account here: ').$u) }}" target="_blank" rel="noopener" aria-label="WhatsApp: {{ $p[0] }}"><i class="fab fa-whatsapp"></i> {{ $sw ? 'Tuma' : 'Send' }}</a></div>
            @endforeach
        </div>
        <div class="row g-3 mb-4 text-center">
            <div class="col-4"><div class="hub-dl h-100"><div class="fs-6 fw-bold">{{ $sales }}</div><small>{{ $sw ? 'Mauzo' : 'Sales' }}</small></div></div>
            <div class="col-4"><div class="hub-dl h-100"><div class="fs-6 fw-bold">{{ $money($owed) }}</div><small>{{ $sw ? 'Utalipwa' : 'To be paid' }}</small></div></div>
            <div class="col-4"><div class="hub-dl h-100"><div class="fs-6 fw-bold">{{ $money($paid) }}</div><small>{{ $sw ? 'Umelipwa' : 'Paid out' }}</small></div></div>
        </div>
        @unless ($byOwner || $a->kind === 'customer')
        <details class="hub-dl mb-4" @if ($errors->any() || $clients->isEmpty()) open @endif><summary class="fw-bold">{{ $sw ? 'Sajili mteja' : 'Register a client' }}</summary>
            <form method="POST" action="{{ $b }}/agent/client" class="hub-form mt-3">@csrf
                <label class="form-label" for="ac-n">{{ $sw ? 'Jina la mteja' : 'Name of the client' }}</label><input id="ac-n" name="name" class="form-control mb-2" maxlength="120" value="{{ old('name') }}" required>
                <label class="form-label" for="ac-b">{{ $sw ? 'Biashara' : 'Business' }}</label><input id="ac-b" name="business" class="form-control mb-2" maxlength="120" value="{{ old('business') }}">
                <label class="form-label" for="ac-p">{{ $sw ? 'Simu ya mteja' : 'Phone of the client' }}</label><input id="ac-p" name="phone" type="tel" inputmode="tel" class="form-control mb-2" value="{{ old('phone') }}" required>
                @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <label class="form-label" for="ac-m">{{ $sw ? 'Anahitaji nini?' : 'What do they need?' }}</label><textarea id="ac-m" name="need" class="form-control mb-2" rows="2" maxlength="500" required>{{ old('need') }}</textarea>
                <p class="small text-muted">{{ $sw ? 'Hakikisha mteja amekubali tumpigie.' : 'Make sure the client agreed to our call.' }}</p>
                <button class="btn btn-brand w-100">{{ $sw ? 'Sajili' : 'Register' }}</button>
            </form></details>
        @endunless
        @if ($earnings->isNotEmpty())
            <h2 class="h5">{{ $sw ? 'Mapato' : 'Earnings' }}</h2>
            <ul class="list-group mb-4">@foreach ($earnings as $e)<li class="list-group-item d-flex justify-content-between"><span>{{ $e->title() }}<br><small class="text-muted">{{ $e->created_at->format('d/m/Y') }} · {{ $pay[$e->status] }}{{ $e->paid_note ? ' · '.$e->paid_note : '' }}</small></span><strong class="text-nowrap">{{ $money($e->amount_tzs) }}</strong></li>@endforeach</ul>
        @endif
        @if ($clients->isNotEmpty())
            <h2 class="h5">{{ $sw ? 'Wateja wangu' : 'My clients' }}</h2>
            <ul class="list-group">@foreach ($clients as $c)<li class="list-group-item d-flex justify-content-between"><span>{{ $c->business ?: $c->name }}<br><small class="text-muted">{{ $c->created_at->format('d/m/Y') }}</small></span><span class="small">{{ $lead[$c->status] ?? $c->status }}</span></li>@endforeach</ul>
        @endif
    @endif
</div></section>
