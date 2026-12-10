<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $sw ? '/sw/' : '/' }}">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Blogu' : 'Blog' }}</li></ol></nav>
        <h1>{{ $sw ? 'Blogu ya RehoSpace' : 'RehoSpace Blog' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Mafunzo mafupi ya kusimamia biashara yako vizuri zaidi.' : 'Short, practical lessons for running your business better.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        @if ($posts->isEmpty())
            <p class="text-muted">{{ $sw ? 'Makala zinakuja hivi karibuni.' : 'Articles are coming soon.' }}</p>
        @else
            <div class="row g-4">
                @foreach ($posts as $p)
                    <div class="col-md-6 col-lg-4">
                        <a class="hub-card" href="{{ ($p->lang === 'sw' ? '/sw' : '').'/blog/'.$p->slug }}">
                            @if ($p->cover)<img src="/media/{{ $p->cover }}" alt="" loading="lazy">@endif
                            <div class="hub-card-body">
                                @if ($p->productName())<span class="hub-tag">{{ $p->productName() }}</span>@endif
                                <h2>{{ $p->title }}</h2>
                                @if ($p->summary)<p>{{ $p->summary }}</p>@endif
                                <small>{{ optional($p->publish_at ?? $p->created_at)->format('d M Y') }}</small>
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
            <div class="mt-4">{{ $posts->links() }}</div>
        @endif
    </div>
</section>
