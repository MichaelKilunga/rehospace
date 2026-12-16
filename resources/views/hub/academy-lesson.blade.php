<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; $embed = $lesson->embedUrl(); @endphp
<section class="page-hero py-4">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/academy/learn">{{ $l->track->name($sw) }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $lesson->course->title($sw) }}</li></ol></nav>
        <h1 class="h3">{{ $lesson->title($sw) }}</h1>
    </div>
</section>
<section class="section pt-3">
    <div class="container" style="max-width:860px">
        @if ($yt = \App\Support\YouTube::id($lesson->video_url))
            <div class="mb-4">@include('hub.video', ['id' => $yt, 'title' => $lesson->title($sw)])</div>
        @elseif ($embed)
            <div class="ratio ratio-16x9 mb-4"><iframe src="{{ $embed }}" title="{{ $lesson->title($sw) }}" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen loading="lazy"></iframe></div>
        @elseif ($lesson->video_url)
            <p><a class="btn btn-outline-brand" href="{{ $lesson->video_url }}" target="_blank" rel="noopener"><i class="fas fa-play me-2"></i>{{ $sw ? 'Tazama video' : 'Watch the video' }}</a></p>
        @endif
        @if ($lesson->body($sw))<div class="hub-body">{!! \Illuminate\Support\Str::markdown($lesson->body($sw), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>@endif
        @if ($lesson->file_key)<p class="mt-3"><a class="btn btn-outline-brand" href="/academy/lesson/{{ $lesson->id }}/file"><i class="fas fa-download me-2"></i>{{ $sw ? 'Pakua faili la somo' : 'Download the lesson file' }}</a></p>@endif
        <div class="d-flex flex-wrap gap-2 align-items-center mt-4">
            @if ($prev)<a class="btn btn-outline-brand" href="{{ $b }}/academy/lesson/{{ $prev->id }}">&larr; {{ $sw ? 'Lililopita' : 'Previous' }}</a>@endif
            <form method="POST" action="{{ $b }}/academy/lesson/{{ $lesson->id }}/done" class="ms-auto">@csrf
                <button class="btn btn-brand btn-lg">@if ($done)<i class="fas fa-check me-2"></i>@endif{{ $next ? ($sw ? 'Nimemaliza, somo linalofuata' : 'Done, next lesson') : ($sw ? 'Nimemaliza' : 'Done') }}</button>
            </form>
        </div>
    </div>
</section>
