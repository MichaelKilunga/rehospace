<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Duka' : 'Store' }}</li></ol></nav>
        <h1>{{ $sw ? 'Duka la Mafunzo' : 'Learning Store' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Vitabu na miongozo ya vitendo, Familia Pro na mentorship. Lipa kwa simu, pakua papo hapo.' : 'Practical e-books and guides, Familia Pro and mentorship. Pay by phone, download at once.' }}</p>
        @if ($member)
            <a class="btn btn-white mt-2" href="{{ $b }}/familia"><i class="fas fa-book-open me-2"></i>{{ $sw ? 'Maktaba yangu' : 'My library' }}</a>
        @endif
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        @if ($products->isEmpty())
            <p class="text-center text-muted">{{ $sw ? 'Bidhaa mpya zinakuja hivi karibuni.' : 'New items are coming soon.' }}</p>
        @else
            <div class="row g-4">
                @foreach ($products as $p)
                    <div class="col-sm-6 col-lg-4">
                        <a class="hub-card" href="{{ $p->url($sw) }}">
                            @if ($p->coverUrl())<img src="{{ $p->coverUrl() }}" alt="{{ $p->title($sw) }}" loading="lazy">@endif
                            <div class="hub-card-body">
                                <span class="hub-tag">{{ $p->typeLabel($sw) }}</span>
                                <h2>{{ $p->title($sw) }}</h2>
                                @if ($p->summary($sw))<p>{{ $p->summary($sw) }}</p>@endif
                                @php $from = $p->fromPrice(); @endphp
                                @if ($from !== null)<strong>{{ $from > 0 ? (count($p->offers()) > 1 ? ($sw ? 'Kuanzia ' : 'From ') : '').\App\Models\StoreProduct::money($from) : ($sw ? 'Bure' : 'Free') }}</strong>@endif
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>
