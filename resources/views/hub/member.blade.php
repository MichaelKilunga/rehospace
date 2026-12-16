<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $b = $sw ? '/sw' : '';
    $tz = 'Africa/Dar_es_Salaam';
    $labels = [
        'pending' => $sw ? 'Inasubiri malipo' : 'Waiting for payment',
        'completed' => $sw ? 'Imelipwa' : 'Paid',
        'failed' => $sw ? 'Haikufanikiwa' : 'Failed',
        'expired' => $sw ? 'Muda umeisha' : 'Expired',
        'amount_mismatch' => $sw ? 'Kiasi hakilingani, tutakupigia' : 'Wrong amount, we will call you',
        'refunded' => $sw ? 'Imerudishwa' : 'Refunded',
    ];
@endphp
@if ($byOwner)
<div class="alert alert-warning text-center mb-0 rounded-0">
    <i class="fas fa-user-secret me-1"></i> Viewing as this member ({{ $m->name ?: $m->phone }}). Paying is turned off.
    <form method="POST" action="{{ $b }}/familia/signout" class="d-inline">@csrf<button class="btn btn-sm btn-dark ms-2">Stop viewing</button></form>
</div>
@endif
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Jiunge Reho' : 'Join Reho' }}</li></ol></nav>
        <h1>{{ $sw ? 'Karibu' : 'Welcome' }}{{ $m->name ? ', '.$m->name : '' }}</h1>
        <p class="lead mt-3">
            @if ($m->isPro())
                <span class="hub-tag hub-tag-light"><i class="fas fa-star me-1"></i>Familia Pro</span>
                {{ $sw ? 'hadi '.$m->pro_until->timezone($tz)->format('d/m/Y') : 'until '.$m->pro_until->timezone($tz)->format('d/m/Y') }}
            @else
                {{ $sw ? 'Maktaba yako na malipo yako yote yako hapa.' : 'Your library and all your payments are here.' }}
            @endif
        </p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

        @if (\App\Models\Setting::enabled('agents') && \App\Models\HubAgent::where('subscriber_id', $m->id)->exists())
            <p class="mb-4"><a class="btn btn-brand" href="{{ $b }}/agent"><i class="fas fa-handshake me-2"></i>{{ $sw ? 'Eneo la wakala' : 'Agent area' }}</a></p>
        @endif

        @if (\App\Models\HubAgent::referralsOpen() && ! \App\Models\HubAgent::where('subscriber_id', $m->id)->exists())
            <p class="mb-4"><a class="btn btn-outline-brand" href="{{ $sw ? '/sw/alika' : '/refer' }}"><i class="fas fa-gift me-2"></i>{{ $sw ? 'Alika mwenzako, upate zawadi' : 'Bring another business, get a reward' }}</a></p>
        @endif

        <h2 class="h4 mb-3"><i class="fas fa-book-open me-2"></i>{{ $sw ? 'Maktaba yangu' : 'My library' }}</h2>
        @if ($library->isEmpty())
            <div class="hub-dl mb-4">
                <p class="mb-3">{{ $sw ? 'Bado huna kitu kwenye maktaba.' : 'Nothing in your library yet.' }}</p>
                <a class="btn btn-brand" href="{{ $b }}/store">{{ $sw ? 'Tazama duka' : 'See the store' }}</a>
            </div>
        @else
            <div class="row g-3 mb-4">
                @foreach ($library as $p)
                    <div class="col-md-6 col-lg-4">
                        <div class="hub-dl">
                            <span class="hub-tag">{{ $p->typeLabel($sw) }}</span>
                            <h3 class="h5 mt-2">{{ $p->title($sw) }}</h3>
                            @if ($p->isEbook() && $p->file_key)
                                <a class="btn btn-brand w-100 mt-2" href="{{ $b }}/store/{{ $p->slug }}/read"><i class="fas fa-book-reader me-2"></i>{{ $sw ? 'Soma' : 'Read' }}</a>
                                @if ($p->level === 'download')
                                    <a class="btn btn-outline-brand w-100 mt-2" href="{{ $b }}/store/{{ $p->slug }}/download"><i class="fas fa-download me-2"></i>{{ $sw ? 'Pakua PDF' : 'Download PDF' }}</a>
                                @elseif ($p->download_on)
                                    <a class="small d-block mt-2" href="{{ $p->url($sw) }}">{{ $sw ? 'Unataka kupakua? Ona bei' : 'Want to download? See the price' }}</a>
                                @endif
                            @elseif ($p->type === 'workbook' && $p->file_key)
                                <a class="btn btn-brand w-100 mt-2" href="{{ $b }}/store/{{ $p->slug }}/download"><i class="fas fa-download me-2"></i>{{ $sw ? 'Pakua faili' : 'Download the file' }}</a>
                            @elseif ($p->type === 'session')
                                <p class="small text-muted mb-0">{{ $sw ? 'Tutakupigia kupanga muda wa kipindi.' : 'We will call you to book the session.' }}</p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <p class="mb-4"><a class="btn btn-outline-brand" href="{{ $b }}/store"><i class="fas fa-store me-2"></i>{{ $sw ? 'Duka la mafunzo' : 'Learning store' }}</a></p>

        @if ($orders->isNotEmpty())
            <h2 class="h4 mb-3"><i class="fas fa-receipt me-2"></i>{{ $sw ? 'Malipo yangu' : 'My payments' }}</h2>
            <div class="hub-dl mb-4">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <tbody>
                        @foreach ($orders as $o)
                            <tr>
                                <td>{{ $o->created_at->timezone($tz)->format('d/m/Y') }}</td>
                                <td>{{ $o->product?->title($sw) }}</td>
                                <td class="text-nowrap">{{ \App\Models\StoreProduct::money($o->amount_tzs) }}</td>
                                <td>{{ $labels[$o->status] ?? $o->status }}</td>
                                <td class="small text-muted">{{ $o->reference }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="d-flex flex-wrap gap-2 align-items-center">
            <a class="btn btn-outline-brand" href="{{ $b }}/join">{{ $m->sms_ok && ! $m->unsubscribed_at ? ($sw ? 'Badilisha ujumbe ninaopokea' : 'Change the messages I get') : ($sw ? 'Pokea habari kwa SMS' : 'Get news by SMS') }}</a>
            <form method="POST" action="{{ $b }}/familia/signout">@csrf<button class="btn btn-link">{{ $sw ? 'Toka' : 'Sign out' }}</button></form>
        </div>
    </div>
</section>
