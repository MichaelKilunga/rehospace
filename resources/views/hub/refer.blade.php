<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero"><div class="container">
    <h1>{{ $sw ? 'Mwalike mfanyabiashara mwenzako' : 'Bring another business' }}</h1>
    <p class="lead mt-3">{{ $sw ? 'Unamjua mtu anayehangaika na daftari? Mtumie link yako. Akinunua, unapata zawadi.' : 'Know someone still struggling with a notebook? Send them your link. When they buy, you get a reward.' }}</p></div>
    @{{MOUNTAINS}}
</section>
<section class="section"><div class="container" style="max-width:640px"><div class="hub-dl">
    <ol class="mb-4"><li>{{ $sw ? 'Pata link yako hapa.' : 'Get your link here.' }}</li><li>{{ $sw ? 'Mtumie mwenzako kwa WhatsApp.' : 'Send it on WhatsApp.' }}</li><li>{{ $sw ? 'Akilipa, zawadi yako inaonekana kwenye akaunti yako, na tunakutumia.' : 'When they pay, your reward shows in your account and we send it to you.' }}</li></ol>
    <form method="POST" action="{{ $sw ? '/sw/alika' : '/refer' }}">@csrf<button class="btn btn-brand btn-lg w-100">{{ $m ? ($sw ? 'Nipe link yangu' : 'Give me my link') : ($sw ? 'Ingia kwa simu, upate link' : 'Sign in by phone and get your link') }}</button></form>
</div></div></section>
