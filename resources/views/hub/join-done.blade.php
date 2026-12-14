<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero">
    <div class="container">
        <h1>{{ $title }}</h1>
        <p class="lead mt-3">{{ $text }}</p>
        <a class="btn btn-white btn-lg mt-3" href="{{ $sw ? '/sw/' : '/' }}">{{ $sw ? 'Rudi mwanzo' : 'Back to the home page' }}</a>
    </div>
    @{{MOUNTAINS}}
</section>
<div class="pb-5"></div>
