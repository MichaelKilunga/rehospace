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
                            @if ($p->expires_at)<span class="ms-1 text-muted">· {{ $sw ? 'hadi' : 'until' }} {{ $p->expires_at->timezone('Africa/Dar_es_Salaam')->format('d/m/Y') }}</span>@endif
                        </div>
                    </div>
                    @if ($p->open_url)
                        <a class="btn btn-brand btn-lg" href="{{ $p->open_url }}" rel="noopener">{{ $sw ? 'Fungua' : 'Open' }}</a>
                    @endif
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

        <div class="d-flex flex-wrap gap-2 mt-4">
            <a class="btn btn-outline-brand" href="{{ $b }}/account/details"><i class="fas fa-user-pen me-1"></i>{{ $sw ? 'Taarifa zangu' : 'My details' }}</a>
            @if (\App\Support\SitePage::signinOn())<a class="btn btn-outline-brand" href="{{ $b }}/familia"><i class="fas fa-people-roof me-1"></i>{{ $sw ? 'Familia: maktaba na mafunzo' : 'Familia: library and lessons' }}</a>@endif
            <form method="POST" action="{{ $b }}/account/signout">@csrf<button class="btn btn-outline-secondary" type="submit"><i class="fas fa-right-from-bracket me-1"></i>{{ $sw ? 'Toka' : 'Sign out' }}</button></form>
        </div>
    </div>
</section>
