<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; $running = $enrolment && $enrolment->isRunning(); @endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/learn">{{ $sw ? 'Jifunze' : 'Learn' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $c->title }}</li></ol></nav>
        <h1>{{ $c->title }}</h1>
        @if ($c->summary)<p class="lead mt-3">{{ $c->summary }}</p>@endif
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:860px">
        @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
        @if ($c->status !== 'published')<div class="alert alert-warning">Draft: only staff can see this course.</div>@endif
        <ol class="list-group list-group-numbered mb-4">
            @forelse ($lessons as $l)
                <li class="list-group-item d-flex justify-content-between align-items-start">
                    <a class="ms-2 me-auto" href="{{ $l->url() }}"><strong>{{ $l->title }}</strong>@if ($l->summary)<br><small class="text-muted">{{ $l->summary }}</small>@endif</a>
                    @if ($l->minutes)<span class="small text-muted">{{ $sw ? 'dak. '.$l->minutes : $l->minutes.' min' }}</span>@endif
                </li>
            @empty
                <li class="list-group-item">{{ $sw ? 'Somo la kwanza linakuja hivi karibuni.' : 'The first lesson is coming soon.' }}</li>
            @endforelse
        </ol>
        <div class="hub-dl" id="sms">
            <h2 class="h4"><i class="fas fa-comment-sms me-2"></i>{{ $sw ? 'Pokea masomo kwa SMS' : 'Get the lessons by SMS' }}</h2>
            @if ($running)
                <p class="mb-0">{{ $sw ? 'Unapokea kozi hii. Somo linalofuata litakuja kwa SMS. Kila SMS ina link ya kuacha.' : 'You are taking this course. The next lesson comes by SMS. Every SMS has a link to stop.' }}</p>
            @else
                <p>{{ $sw ? 'Tutakutumia somo la kwanza sasa hivi, kisha moja kila baada ya siku '.$c->drip_days.'. Ni bure. Unaweza kuacha wakati wowote.' : 'We send the first lesson now, then one every '.$c->drip_days.' days. It is free, and you can stop at any time.' }}</p>
                <form method="POST" action="{{ $c->url() }}/sms">@csrf
                    <button class="btn btn-brand btn-lg"><i class="fas fa-paper-plane me-2"></i>{{ $member ? ($sw ? 'Nitumie masomo' : 'Send me the lessons') : ($sw ? 'Ingia kwa simu, nitumie masomo' : 'Sign in by phone and send me the lessons') }}</button>
                </form>
            @endif
        </div>
    </div>
</section>
