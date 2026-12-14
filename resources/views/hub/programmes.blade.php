<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; $icons = ['ipt' => 'fa-hard-hat', 'internship' => 'fa-laptop-code', 'course' => 'fa-chalkboard-teacher']; @endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item"><a href="{{ $b }}/careers">{{ $sw ? 'Ajira na Mafunzo' : 'Careers' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Nafasi za mafunzo' : 'Programmes' }}</li></ol></nav>
        <h1>{{ $sw ? 'IPT, Internship na Kozi Fupi' : 'IPT, Internships and Short Courses' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Jifunze kwa kufanya kazi halisi pamoja na timu ya RehoSpace. Omba, tukupitie, ukikubaliwa utalipia kuthibitisha nafasi yako.' : 'Learn by doing real work with the RehoSpace team. Apply, we review, and once accepted you pay to confirm your place.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        @forelse ($programmes as $p)
            @php $left = $p->seatsLeft(); $open = $p->isOpen(); @endphp
            <div class="hub-dl mb-4">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div>
                        <span class="hub-tag"><i class="fas {{ $icons[$p->type] ?? 'fa-book' }} me-1"></i>{{ $p->typeLabel($sw) }}</span>
                        <h2 class="mt-2 mb-1">{{ $p->title($sw) }}</h2>
                    </div>
                    @if ($open)<span class="hub-tag" style="background:#DCF8E6;color:#0B5A30">{{ $sw ? 'Maombi yako wazi' : 'Applications open' }}</span>
                    @else<span class="hub-tag" style="background:#ECEAF0;color:#6b6480">{{ $sw ? 'Imefungwa' : 'Closed' }}</span>@endif
                </div>
                @if ($p->summary($sw))<p class="mt-2">{{ $p->summary($sw) }}</p>@endif
                <ul class="list-unstyled small text-muted mb-3">
                    @if ($p->starts_on)<li><i class="fas fa-calendar me-2"></i>{{ $p->starts_on->format('d/m/Y') }}{{ $p->ends_on ? ' – '.$p->ends_on->format('d/m/Y') : '' }}</li>@endif
                    <li><i class="fas fa-map-marker-alt me-2"></i>{{ \App\Models\Programme::MODES[$p->mode][$sw ? 0 : 1] ?? '' }}</li>
                    @if ($p->apply_by)<li><i class="fas fa-hourglass-half me-2"></i>{{ $sw ? 'Omba kabla ya '.$p->apply_by->format('d/m/Y') : 'Apply by '.$p->apply_by->format('d/m/Y') }}</li>@endif
                    @if ($left !== null)<li><i class="fas fa-chair me-2"></i>{{ $sw ? 'Nafasi zilizobaki: '.$left : 'Places left: '.$left }}</li>@endif
                    <li><i class="fas fa-wallet me-2"></i>{{ $sw ? 'Ada: tunakueleza ukikubaliwa' : 'Fee: we tell you when you are accepted' }}</li>
                </ul>
                @if ($p->body($sw))<details class="mb-3"><summary>{{ $sw ? 'Maelezo zaidi' : 'More details' }}</summary><div class="hub-body mt-2">{!! \Illuminate\Support\Str::markdown($p->body($sw), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div></details>@endif
                @if ($open && $p->form_url)
                    <a class="btn btn-brand btn-lg" href="{{ $p->form_url }}" target="_blank" rel="noopener"><i class="fas fa-pen me-2"></i>{{ $sw ? 'Omba sasa' : 'Apply now' }}</a>
                @endif
            </div>
        @empty
            <div class="hub-dl text-center">
                <p class="mb-3">{{ $sw ? 'Hakuna nafasi zilizo wazi kwa sasa. Jiunge na Familia upate taarifa nafasi zikifunguliwa.' : 'No open places right now. Join the Familia to hear when the next intake opens.' }}</p>
                <a class="btn btn-brand" href="{{ $b }}/join?learner=1">{{ $sw ? 'Nijulishe' : 'Tell me' }}</a>
            </div>
        @endforelse
        <p class="small text-muted text-center mt-3 mb-0">{{ $sw ? 'Hatuahidi ajira. Tunaahidi mafunzo ya kweli, kazi halisi na barua ya kuthibitisha ulichofanya.' : 'We do not promise jobs. We promise real training, real work and a letter confirming what you did.' }}</p>
    </div>
</section>
