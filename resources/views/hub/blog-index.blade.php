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
        @php $base = $sw ? '/sw/blog' : '/blog'; @endphp
        <nav class="blog-tabs mb-4" aria-label="{{ $sw ? 'Aina za machapisho' : 'Blog categories' }}">
            <a href="{{ $base }}?type=articles" @class(['on' => $tab === 'articles']) @if ($tab === 'articles') aria-current="page" @endif><i class="fas fa-book-open me-2"></i>{{ $sw ? 'Makala' : 'Articles' }}</a>
            <a href="{{ $base }}?type=posts" @class(['on' => $tab === 'posts']) @if ($tab === 'posts') aria-current="page" @endif><i class="fas fa-images me-2"></i>{{ $sw ? 'Machapisho' : 'Posts' }}</a>
        </nav>
        @if ($posts->isEmpty())
            <p class="text-muted">{{ $tab === 'posts' ? ($sw ? 'Machapisho yanakuja hivi karibuni.' : 'Posts are coming soon.') : ($sw ? 'Makala zinakuja hivi karibuni.' : 'Articles are coming soon.') }}</p>
        @else
            <div class="row g-4">
                @foreach ($posts as $p)
                    <div class="col-md-6 col-lg-4">
                        <a class="hub-card" href="{{ $p->type === 'social' ? '/p/'.$p->code : ($p->lang === 'sw' ? '/sw' : '').'/blog/'.$p->slug }}">
                            @if ($p->cover)<img src="/media/{{ $p->cover }}" alt="" loading="lazy">@endif
                            <div class="hub-card-body">
                                @if ($p->productName())<span class="hub-tag">{{ $p->productName() }}</span>@endif
                                <h2>{{ $p->title }}</h2>
                                @if ($p->summary)<p>{{ $p->summary }}</p>@elseif ($p->type === 'social' && $p->caption)<p>{{ \Illuminate\Support\Str::limit(strip_tags($p->caption), 140) }}</p>@endif
                                <small>{{ optional($p->publish_at ?? $p->created_at)->timezone('Africa/Dar_es_Salaam')->format('d M Y') }}</small>
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
            <div class="mt-4">{{ $posts->links() }}</div>
        @endif
        <div class="mt-5">@include('hub.follow')</div>
        <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    </div>
</section>
