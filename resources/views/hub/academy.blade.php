<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $b = $sw ? '/sw' : '';
    $money = fn ($v) => \App\Models\StoreProduct::money((int) $v);
    $icons = ['kids' => 'fa-child', 'college' => 'fa-user-graduate', 'career' => 'fa-briefcase'];
@endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item active" aria-current="page">Reho Academy</li></ol></nav>
        <h1>Reho Academy</h1>
        <p class="lead mt-3">{{ $sw ? 'Masomo ya kompyuta na programming mtandaoni, hatua kwa hatua, na darasa la moja kwa moja kila wiki na mwalimu wa RehoSpace.' : 'Online computer and programming lessons, step by step, with a live class every week led by a RehoSpace tutor.' }}</p>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <a class="btn btn-white btn-lg" href="{{ $b }}/academy/account">{{ $member ? ($sw ? 'Akaunti yangu' : 'My account') : ($sw ? 'Anza sasa' : 'Start now') }}</a>
            <a class="btn btn-outline-light btn-lg" href="{{ $b }}/academy/kids"><i class="fas fa-child me-2"></i>{{ $sw ? 'Mtoto: ingia hapa' : 'Kids: sign in here' }}</a>
        </div>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        @if ($tracks->isEmpty())
            <p class="text-center text-muted">{{ $sw ? 'Usajili unafunguliwa hivi karibuni.' : 'Registration opens soon.' }}</p>
        @endif
        <div class="row g-4">
            @foreach ($tracks as $t)
                <div class="col-lg-4">
                    <div class="hub-dl d-flex flex-column">
                        <h2><i class="fas {{ $icons[$t->key] ?? 'fa-book' }} me-2"></i>{{ $t->name($sw) }}</h2>
                        @if ($t->summary($sw))<p>{{ $t->summary($sw) }}</p>@endif
                        @if ($t->body($sw))<div class="small text-muted mb-2">{!! \Illuminate\Support\Str::markdown($t->body($sw), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>@endif
                        <ul class="list-unstyled small mb-3">
                            @if ($t->liveLabel($sw))<li><i class="fas fa-video me-2 text-muted"></i>{{ $sw ? 'Darasa la moja kwa moja:' : 'Live class:' }} {{ $t->liveLabel($sw) }}</li>@endif
                            @if ($t->price_month_tzs !== null)<li><i class="fas fa-calendar me-2 text-muted"></i>{{ $money($t->price_month_tzs) }} {{ $sw ? 'kwa mwezi' : 'a month' }}{{ $t->isKids() ? ($sw ? ', kwa kila mtoto' : ', per child') : '' }}</li>@endif
                            @if ($t->price_term_tzs !== null && $term)<li><i class="fas fa-school me-2 text-muted"></i>{{ $money($t->price_term_tzs) }} {{ $sw ? 'kwa muhula' : 'a school term' }} ({{ $term->name }})</li>@endif
                            @if ($t->isKids() && $t->sibling_discount)<li><i class="fas fa-users me-2 text-muted"></i>{{ $sw ? 'Punguzo la '.$t->sibling_discount.'% kwa kila mtoto wa ziada' : $t->sibling_discount.'% off each extra child' }}</li>@endif
                        </ul>
                        <a class="btn btn-brand w-100 mt-auto" href="{{ $b }}/academy/account">{{ $t->isKids() ? ($sw ? 'Msajili mtoto' : 'Register a child') : ($sw ? 'Jiunge' : 'Join') }}</a>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="row g-4 mt-2">
            <div class="col-md-4"><h3 class="h6"><i class="fas fa-mobile-alt me-2"></i>{{ $sw ? 'Mtoto hahitaji simu' : 'No phone needed for children' }}</h3><p class="small text-muted">{{ $sw ? 'Mzazi anamsajili mtoto na kumpa jina la kuingia na PIN. Mzazi anaona maendeleo yake.' : 'The parent registers the child and gives them a username and PIN, and can see their progress.' }}</p></div>
            <div class="col-md-4"><h3 class="h6"><i class="fas fa-video me-2"></i>{{ $sw ? 'Darasa kila wiki' : 'A class every week' }}</h3><p class="small text-muted">{{ $sw ? 'Kwenye Google Meet. Tunatuma SMS ya kukumbusha saa moja kabla.' : 'On Google Meet. We send an SMS reminder one hour before.' }}</p></div>
            <div class="col-md-4"><h3 class="h6"><i class="fas fa-wallet me-2"></i>{{ $sw ? 'Lipa kwa simu' : 'Pay by phone' }}</h3><p class="small text-muted">{{ $sw ? 'Kwa mwezi au kwa muhula wa shule, kwa M-Pesa, Mixx by Yas, Airtel Money au Halopesa.' : 'Monthly or per school term, by M-Pesa, Mixx by Yas, Airtel Money or Halopesa.' }}</p></div>
        </div>
    </div>
</section>
