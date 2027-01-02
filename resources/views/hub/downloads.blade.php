<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $sw ? '/sw/' : '/' }}">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Pakua' : 'Download' }}</li></ol></nav>
        <h1>{{ $sw ? 'Pakua bure. Inafanya kazi bila internet.' : 'Download free. Works with no internet.' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Sakinisha kwenye kompyuta ya Windows, jaribu siku 7 bure, kisha nunua ndani ya app kwa simu yako.' : 'Install on a Windows computer, try it free for 7 days, then buy inside the app with your phone.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        <div class="row g-4">
            @include('hub.phone-app')
            @foreach ($apps as $key => $app)
                <div class="col-md-6">
                    <div class="hub-dl">
                        <img src="/{{ $app['logo'] }}" alt="" width="56" height="56" class="mb-3">
                        <h2>{{ $app['name'] }}</h2>
                        <p>{{ $app['for'][$sw ? 0 : 1] }}</p>
                        @if ($r = $releases[$key])
                            <p class="hub-meta mb-3">{{ $sw ? 'Toleo' : 'Version' }} {{ $r->version }} &middot; {{ $r->sizeMb() }} MB &middot; Windows 10/11</p>
                        @endif
                        <a class="btn btn-brand btn-lg w-100" href="{{ ($sw ? '/sw' : '').'/download/'.$key }}">{{ $sw ? 'Pakua bure' : 'Download free' }}</a>
                    </div>
                </div>
            @endforeach
        </div>
        @unless ($on)
            <p class="text-muted mt-4">{{ $sw ? 'Upakuaji unaandaliwa. Tuandikie WhatsApp 0745 814 072 tukutumie link.' : 'Downloads are being prepared. Message us on WhatsApp at +255 745 814 072 for the link.' }}</p>
        @endunless
    </div>
</section>
