<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; $partner = $kind === 'partner'; $path = $partner ? 'partners' : 'talent'; @endphp
<section class="page-hero">
    <div class="container">
        @if ($partner)
            <h1>{{ $sw ? 'Washirika wa RehoSpace' : 'RehoSpace Partners' }}</h1>
            <p class="lead mt-3">{{ $sw ? 'Wataalamu wanaojitegemea, waliopimwa na RehoSpace. Unapata mkataba na risiti ya kampuni, na sisi tunakagua kazi kabla hujaipokea.' : 'Independent professionals checked by RehoSpace. You get a company contract and receipt, and we review the work before you receive it.' }}</p>
            <a class="btn btn-white btn-lg mt-2" href="{{ $b }}/partners/me"><i class="fas fa-user-plus me-2"></i>{{ $sw ? 'Una ujuzi? Omba kuwa mshirika' : 'Have the skills? Apply to be a partner' }}</a>
        @else
            <h1>{{ $sw ? 'Ajiri vijana wenye ujuzi' : 'Hire skilled young people' }}</h1>
            <p class="lead mt-3">{{ $sw ? 'Vijana waliojifunza teknolojia kwa kufanya kazi halisi. Tuambie unamtafuta nani, tutakuunganisha naye.' : 'Young people who learned technology by doing real work. Tell us who you need and we will connect you.' }}</p>
            <a class="btn btn-white btn-lg mt-2" href="{{ $b }}/talent/me"><i class="fas fa-id-card me-2"></i>{{ $sw ? 'Weka wasifu wako' : 'Add your profile' }}</a>
        @endif
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        <div class="row g-4">
            @forelse ($people as $p)
                <div class="col-md-6 col-lg-4"><div class="hub-dl h-100">
                    @if ($partner)<span class="hub-tag"><i class="fas fa-check-circle me-1"></i>{{ $sw ? 'Amethibitishwa na RehoSpace' : 'Verified by RehoSpace' }}</span>@endif
                    <h2 class="h5 mt-2 mb-1">{{ $partner ? $p->name : strtok($p->name, ' ') }}</h2>
                    <p class="mb-2">{{ $p->headline }}{{ $p->city ? ' · '.$p->city : '' }}</p>
                    <p class="small text-muted mb-2">{{ implode(' · ', $p->skillList()) }}</p>
                    @if ($partner)<a href="{{ $b }}/partners/{{ $p->slug }}">{{ $sw ? 'Ona wasifu' : 'See profile' }}</a>@endif
                </div></div>
            @empty
                <div class="col-12"><p>{{ $sw ? 'Orodha inaandaliwa. Tuambie unachohitaji hapa chini.' : 'The list is being prepared. Tell us what you need below.' }}</p></div>
            @endforelse
        </div>
        <div class="hub-dl mt-4" style="max-width:640px">
            <h2 class="h4">{{ $partner ? ($sw ? 'Una kazi?' : 'Have a job for us?') : ($sw ? 'Unamtafuta nani?' : 'Who are you looking for?') }}</h2>
            @include('hub.lead-form', ['source' => $partner ? 'contact' : 'talent', 'ask' => $partner ? ($sw ? 'Eleza kazi yako kwa ufupi' : 'Describe the work briefly') : ($sw ? 'Unahitaji mtu wa kazi gani, na lini?' : 'What kind of person do you need, and when?')])
        </div>
    </div>
</section>
