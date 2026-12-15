<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero"><div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/partners">{{ $sw ? 'Washirika' : 'Partners' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $p->name }}</li></ol></nav>
    <span class="hub-tag hub-tag-light"><i class="fas fa-check-circle me-1"></i>{{ $sw ? 'Amethibitishwa na RehoSpace' : 'Verified by RehoSpace' }}</span>
    <h1>{{ $p->name }}</h1><p class="lead mt-3">{{ $p->headline }}{{ $p->city ? ' · '.$p->city : '' }}</p></div>
    @{{MOUNTAINS}}
</section>
<section class="section"><div class="container" style="max-width:760px">
    <div class="hub-dl">
        <p>@foreach ($p->skillList() as $s)<span class="hub-tag me-1">{{ $s }}</span>@endforeach</p>
        @if ($p->about)<p style="white-space:pre-line">{{ $p->about }}</p>@endif
        @if ($p->portfolio_url)<p><a href="{{ $p->portfolio_url }}" target="_blank" rel="noopener nofollow">{{ $sw ? 'Ona kazi zake' : 'See their work' }}</a></p>@endif
        <p class="small text-muted">{{ $sw ? 'Mshirika ni mtaalamu anayejitegemea. Mkataba na malipo yote ni kupitia RehoSpace; usimlipe moja kwa moja.' : 'Partners are independent professionals. The contract and all payments go through RehoSpace; do not pay them directly.' }}</p>
    </div>
    <div class="hub-dl mt-4"><h2 class="h4">{{ $sw ? 'Omba afanye kazi yako' : 'Ask for this partner' }}</h2>
        @include('hub.lead-form', ['source' => 'contact', 'ask' => ($sw ? 'Eleza kazi yako (mtaje ' : 'Describe the work (mention ').$p->name.')'])</div>
</div></section>
