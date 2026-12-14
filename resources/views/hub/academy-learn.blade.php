<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; $tz = 'Africa/Dar_es_Salaam'; @endphp
@if ($byOwner)
<div class="alert alert-warning text-center mb-0 rounded-0"><i class="fas fa-user-secret me-1"></i> Viewing as {{ $l->first_name }}. Marking lessons done is turned off.
    <form method="POST" action="{{ $b }}/academy/kids/signout" class="d-inline">@csrf<button class="btn btn-sm btn-dark ms-2">Stop viewing</button></form></div>
@endif
<section class="page-hero">
    <div class="container">
        <span class="hub-tag hub-tag-light">{{ $l->track->name($sw) }}</span>
        <h1>{{ $sw ? 'Habari' : 'Hello' }}, {{ $l->is_child ? $l->first_name : ($sw ? 'karibu' : 'welcome') }}!</h1>
        @if ($next && $l->isPaid())
            <p class="lead mt-3"><i class="fas fa-video me-2"></i>{{ $sw ? 'Darasa lijalo:' : 'Next live class:' }} {{ \App\Models\AcademyTrack::DAYS[$next->dayOfWeek][$sw ? 0 : 1] }} {{ $next->format('d/m, H:i') }}
                @if ($l->track->meet_url && $next->subMinutes(30)->isPast())<a class="btn btn-white btn-sm ms-2" href="{{ $l->track->meet_url }}" target="_blank" rel="noopener">{{ $sw ? 'Ingia darasani' : 'Join the class' }}</a>@endif
            </p>
        @endif
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:900px">
        @if (! $l->isPaid())
            <div class="hub-dl text-center mb-4">
                <p class="fs-5"><i class="fas fa-lock me-2"></i>{{ $l->is_child ? ($sw ? 'Masomo yamefungwa. Mwombe mzazi wako alipie.' : 'The lessons are locked. Ask your parent to pay.') : ($sw ? 'Lipia ili masomo yafunguke.' : 'Pay to open the lessons.') }}</p>
                @unless ($l->is_child)<a class="btn btn-brand" href="{{ $b }}/academy/account#pay">{{ $sw ? 'Lipia sasa' : 'Pay now' }}</a>@endunless
            </div>
        @endif
        @forelse ($courses as $c)
            @php $cDone = $c->lessons->whereIn('id', $done)->count(); @endphp
            <div class="hub-dl mb-3">
                <div class="d-flex justify-content-between align-items-start gap-2"><h2 class="h5 mb-1">{{ $c->title($sw) }}</h2><span class="hub-tag">{{ $cDone }} / {{ $c->lessons->count() }}</span></div>
                @if ($c->summary($sw))<p class="small text-muted">{{ $c->summary($sw) }}</p>@endif
                <ol class="mb-0">
                    @foreach ($c->lessons as $les)
                        <li class="mb-1">
                            @if ($l->isPaid())<a href="{{ $b }}/academy/lesson/{{ $les->id }}">{{ $les->title($sw) }}</a>@else{{ $les->title($sw) }}@endif
                            @if (in_array($les->id, $done))<i class="fas fa-check-circle text-success ms-1" title="{{ $sw ? 'Umemaliza' : 'Done' }}"></i>@endif
                            @if ($les->minutes)<small class="text-muted"> · {{ $sw ? 'dakika '.$les->minutes : $les->minutes.' min' }}</small>@endif
                        </li>
                    @endforeach
                </ol>
            </div>
        @empty
            <p class="text-center text-muted">{{ $sw ? 'Masomo ya kwanza yanaandaliwa. Yatatokea hapa.' : 'The first lessons are being prepared. They will show here.' }}</p>
        @endforelse
        @if ($l->is_child && ! $byOwner)
            <form method="POST" action="{{ $b }}/academy/kids/signout" class="text-center mt-4">@csrf<button class="btn btn-link">{{ $sw ? 'Toka' : 'Sign out' }}</button></form>
        @endif
    </div>
</section>
