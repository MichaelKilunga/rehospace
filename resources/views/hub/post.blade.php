<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $sw ? '/sw/' : '/' }}">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li>@if ($post->type === 'article')<li class="breadcrumb-item"><a href="{{ $sw ? '/sw/blog' : '/blog' }}">{{ $sw ? 'Blogu' : 'Blog' }}</a></li>@endif<li class="breadcrumb-item active" aria-current="page">{{ $post->code }}</li></ol></nav>
        @if ($post->productName())<span class="hub-tag hub-tag-light">{{ $post->productName() }}</span>@endif
        <h1>{{ $post->title }}</h1>
        @if ($post->summary)<p class="lead mt-3">{{ $post->summary }}</p>@endif
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container hub-post">
        <div class="row g-5">
            <div class="col-lg-7">
                @php
                    $items = collect($post->media ?? []);
                    $video = $items->firstWhere('kind', 'video');
                    $image = $items->where('kind', 'image')->firstWhere('size', 'feed') ?? $items->firstWhere('kind', 'image');
                    $imagePath = $image['path'] ?? $post->cover;
                @endphp
                @if ($video)
                    <video class="hub-media" src="/media/{{ $video['path'] }}" @if ($imagePath) poster="/media/{{ $imagePath }}" @endif controls playsinline preload="metadata"></video>
                @elseif ($imagePath)
                    <img class="hub-media" src="/media/{{ $imagePath }}" alt="{{ $post->title }}" loading="lazy">
                @endif
                @if ($html)
                    <article class="hub-body">{!! $html !!}</article>
                @elseif ($post->caption)
                    <p class="hub-caption">{!! nl2br(e($post->caption)) !!}</p>
                @endif

                @if (! empty($post->faq))
                    <section class="hub-faq mt-5">
                        <h2 class="h4">{{ $sw ? 'Maswali yanayoulizwa mara kwa mara' : 'Frequently asked questions' }}</h2>
                        @foreach ($post->faq as $f)
                            <details class="faq-item"><summary>{{ $f['q'] }}</summary><p>{{ $f['a'] }}</p></details>
                        @endforeach
                    </section>
                    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]], $post->faq)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
                @endif

                <section id="lead" class="hub-lead mt-5">
                    <h2 class="h4">{{ $sw ? 'Unataka msaada? Acha namba, tukupigie.' : 'Want help? Leave your number and we will call you.' }}</h2>
                    @if (session('lead_ok'))
                        <div class="alert alert-success mt-3 mb-0">{{ session('lead_ok') }}</div>
                    @else
                        <form method="POST" action="/lead" class="hub-form row g-2 mt-2">
                            @csrf
                            <input type="hidden" name="ref" value="{{ $post->code }}">
                            <input type="hidden" name="product" value="{{ $post->product }}">
                            <input type="hidden" name="source" value="{{ $post->type === 'article' ? 'blog' : 'share' }}">
                            <input type="hidden" name="lang" value="{{ $sw ? 'sw' : 'en' }}">
                            <div class="d-none" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                            <div class="col-sm-5"><input type="text" name="name" class="form-control" value="{{ old('name') }}" maxlength="120" autocomplete="name" placeholder="{{ $sw ? 'Jina lako' : 'Your name' }}" aria-label="{{ $sw ? 'Jina lako' : 'Your name' }}"></div>
                            <div class="col-sm-4"><input type="tel" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone') }}" required inputmode="tel" autocomplete="tel" placeholder="0712 345 678" aria-label="{{ $sw ? 'Namba ya simu' : 'Phone number' }}"></div>
                            <div class="col-sm-3"><button class="btn btn-brand w-100 h-100" type="submit">{{ $sw ? 'Nipigie' : 'Call me' }}</button></div>
                            @error('phone')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
                        </form>
                    @endif
                </section>
            </div>
            <div class="col-lg-5">
                <div class="hub-aside">
                    <a class="btn btn-brand btn-lg w-100" href="{{ $cta['url'] }}" rel="nofollow">{{ $cta['label'] }}</a>
                    <a class="btn btn-whatsapp btn-lg w-100 mt-2" href="{{ \App\Support\Cta::whatsapp($post) }}" target="_blank" rel="noopener nofollow"><i class="fab fa-whatsapp me-2"></i>{{ $sw ? 'Uliza WhatsApp' : 'Ask on WhatsApp' }}</a>
                    <h3 class="mt-4">{{ $sw ? 'Shiriki' : 'Share' }}</h3>
                    <div class="hub-share">
                        <button type="button" class="hub-share-native" data-url="{{ $share['copy'] }}?p=native" data-title="{{ $post->title }}" hidden><i class="fas fa-share-nodes"></i><span>{{ $sw ? 'Shiriki' : 'Share' }}</span></button>
                        <a href="{{ $share['whatsapp'] }}" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i><span>WhatsApp</span></a>
                        <a href="{{ $share['facebook'] }}" target="_blank" rel="noopener" aria-label="Facebook"><i class="fab fa-facebook-f"></i><span>Facebook</span></a>
                        <a href="{{ $share['x'] }}" target="_blank" rel="noopener" aria-label="X"><i class="fab fa-x-twitter"></i><span>X</span></a>
                        <a href="{{ $share['linkedin'] }}" target="_blank" rel="noopener" aria-label="LinkedIn"><i class="fab fa-linkedin-in"></i><span>LinkedIn</span></a>
                        <a href="{{ $share['telegram'] }}" target="_blank" rel="noopener" aria-label="Telegram"><i class="fab fa-telegram"></i><span>Telegram</span></a>
                        <button type="button" class="hub-copy" data-url="{{ $share['copy'] }}?p=copy" data-done="{{ $sw ? 'Imenakiliwa' : 'Copied' }}"><i class="fas fa-link"></i><span>{{ $sw ? 'Nakili link' : 'Copy link' }}</span></button>
                    </div>
                    <p class="text-small text-muted mt-3 mb-0">{{ $sw ? 'Bidhaa ya RehoSpace' : 'A product of RehoSpace' }} &middot; +255 745 814 072</p>
                </div>
            </div>
        </div>
    </div>
</section>
<script src="/js/hub.js?v={{ substr(md5_file(public_path('js/hub.js')), 0, 8) }}" defer></script>
