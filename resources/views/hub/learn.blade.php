<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item"><a href="{{ $b }}/careers">{{ $sw ? 'Ajira na Mafunzo' : 'Careers' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Jifunze' : 'Learn' }}</li></ol></nav>
        <h1>{{ $sw ? 'Jifunze bure na RehoSpace' : 'Learn free with RehoSpace' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Masomo mafupi, ya vitendo, yaliyoandikwa na watu wanaotengeneza mifumo kila siku. Soma hapa, au tukutumie somo moja kwa SMS kila baada ya siku chache.' : 'Short, practical lessons written by people who build systems every day. Read them here, or get one lesson by SMS every few days.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        @forelse ($courses as $c)
            <a class="hub-dl d-block mb-4 text-decoration-none" href="{{ $c->url() }}">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <h2 class="mb-1">{{ $c->title }}</h2>
                    @if (in_array($c->id, $mine, true))<span class="hub-tag" style="background:#DCF8E6;color:#0B5A30"><i class="fas fa-check me-1"></i>{{ $sw ? 'Unasoma' : 'Taking it' }}</span>@endif
                </div>
                @if ($c->summary)<p class="mt-2 mb-2 text-body">{{ $c->summary }}</p>@endif
                <p class="small text-muted mb-0"><i class="fas fa-book-open me-1"></i>{{ $sw ? 'Masomo '.$c->live_count : $c->live_count.' lessons' }}
                    @if ($c->level) · {{ \App\Models\Subscriber::PROFILE['level'][$c->level][$sw ? 0 : 1] ?? '' }}@endif</p>
            </a>
        @empty
            <div class="hub-dl"><p class="mb-0">{{ $sw ? 'Kozi za kwanza zinaandaliwa. Jiunge na Familia ya RehoSpace upate taarifa zikitoka.' : 'The first courses are being prepared. Join the RehoSpace Family to hear when they are out.' }}</p></div>
        @endforelse
    </div>
</section>
