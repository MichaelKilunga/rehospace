<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; $embed = $lesson->embedUrl(); $enc = rawurlencode($share); $txt = rawurlencode($lesson->title.' '.$share); @endphp
<section class="page-hero py-4">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/learn">{{ $sw ? 'Jifunze' : 'Learn' }}</a></li><li class="breadcrumb-item"><a href="{{ $c->url() }}">{{ $c->title }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $n ? ($sw ? 'Somo '.$n : 'Lesson '.$n) : $lesson->title }}</li></ol></nav>
        <h1 class="h3">{{ $lesson->title }}</h1>
        @if ($lesson->minutes)<p class="small mb-0"><i class="far fa-clock me-1"></i>{{ $sw ? 'Dakika '.$lesson->minutes : $lesson->minutes.' minutes' }}</p>@endif
    </div>
</section>
<section class="section pt-3">
    <div class="container" style="max-width:860px">
        @if ($preview)<div class="alert alert-warning">Not published yet: only staff can see this lesson.</div>@endif
        @if ($yt = \App\Support\YouTube::id($lesson->video_url))
            <div class="mb-4">@include('hub.video', ['id' => $yt, 'title' => $lesson->title])</div>
        @elseif ($embed)
            <div class="ratio ratio-16x9 mb-4"><iframe src="{{ $embed }}" title="{{ $lesson->title }}" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen loading="lazy"></iframe></div>
        @elseif ($lesson->video_url)
            <p><a class="btn btn-outline-brand" href="{{ $lesson->video_url }}" target="_blank" rel="noopener nofollow"><i class="fas fa-play me-2"></i>{{ $sw ? 'Tazama video' : 'Watch the video' }}</a></p>
        @endif
        @if ($lesson->body)<div class="hub-body">{!! \Illuminate\Support\Str::markdown($lesson->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>@endif
        <div class="d-flex flex-wrap gap-2 align-items-center mt-4">
            @if ($prev)<a class="btn btn-outline-brand" href="{{ $prev->url() }}">&larr; {{ $sw ? 'Somo lililopita' : 'Previous lesson' }}</a>@endif
            @if ($next)<a class="btn btn-brand ms-auto" href="{{ $next->url() }}">{{ $sw ? 'Somo linalofuata' : 'Next lesson' }} &rarr;</a>
            @else<a class="btn btn-brand ms-auto" href="{{ $c->url() }}#sms">{{ $sw ? 'Pokea masomo mapya kwa SMS' : 'Get new lessons by SMS' }}</a>@endif
        </div>
        <h3 class="h5 mt-5">{{ $sw ? 'Mshirikishe rafiki' : 'Share with a friend' }}</h3>
        <div class="hub-share">
            <a href="https://wa.me/?text={{ $txt }}" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i><span>WhatsApp</span></a>
            <a href="https://www.facebook.com/sharer/sharer.php?u={{ $enc }}" target="_blank" rel="noopener" aria-label="Facebook"><i class="fab fa-facebook-f"></i><span>Facebook</span></a>
            <a href="https://t.me/share/url?url={{ $enc }}" target="_blank" rel="noopener" aria-label="Telegram"><i class="fab fa-telegram"></i><span>Telegram</span></a>
        </div>
    </div>
</section>
