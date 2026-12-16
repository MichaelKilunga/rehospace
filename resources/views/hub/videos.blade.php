<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $here = ($sw ? '/sw' : '').'/videos'; $names = \App\Models\Post::PRODUCTS; @endphp
<section class="page-hero">
    <div class="container">
        <h1>{{ $sw ? 'Ona mifumo ikifanya kazi' : 'See the systems at work' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Video fupi: tatizo, suluhisho, na jinsi ya kuanza.' : 'Short videos: the problem, the answer, and how to start.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        @if ($products->count() > 1)
            <nav class="blog-tabs mb-4 flex-wrap" aria-label="{{ $sw ? 'Chagua mfumo' : 'Choose a system' }}">
                <a href="{{ $here }}" @class(['on' => ! $product])>{{ $sw ? 'Zote' : 'All' }}</a>
                @foreach ($products as $p)<a href="{{ $here }}?product={{ $p }}" @class(['on' => $product === $p])>{{ $names[$p] ?? 'RehoSpace' }}</a>@endforeach
            </nav>
        @endif
        <div class="row g-4">
            @forelse ($videos as $v)
                <div class="col-md-6 col-lg-4"><div class="hub-card">
                    @include('hub.video', ['id' => $v['id'], 'title' => $v['title'], 'sw' => $sw])
                    <div class="hub-card-body"><span class="hub-tag">{{ $names[$v['product']] ?? 'RehoSpace' }}</span>
                        <h2>@if ($v['link'])<a href="{{ $v['link'] }}">{{ $v['title'] }}</a>@else{{ $v['title'] }}@endif</h2>
                        @if ($v['text'])<p>{{ $v['text'] }}</p>@endif</div>
                </div></div>
            @empty
                <div class="col-12"><p>{{ $sw ? 'Video zinakuja. Tufuate YouTube uzipate za kwanza.' : 'Videos are on the way. Follow us on YouTube to see them first.' }}</p></div>
            @endforelse
        </div>
        <p class="mt-5 text-center"><a class="btn btn-outline-brand" href="{{ config('site.social.youtube.2') }}" target="_blank" rel="noopener"><i class="fab fa-youtube me-2"></i>{{ $sw ? 'Tufuate YouTube' : 'Follow us on YouTube' }}</a></p>
    </div>
</section>
@if ($videos->isNotEmpty())
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => $videos->take(30)->map(fn ($v) => array_filter([
    '@type' => 'VideoObject', 'name' => $v['title'], 'description' => $v['text'] ?: $v['title'], 'thumbnailUrl' => \App\Support\YouTube::picture($v['id']),
    'uploadDate' => optional($v['at'])->toAtomString(), 'embedUrl' => 'https://www.youtube-nocookie.com/embed/'.$v['id'], 'contentUrl' => \App\Support\YouTube::watch($v['id']),
]))->all()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endif
