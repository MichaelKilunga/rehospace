<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="section"><div class="container" style="max-width:640px"><div class="hub-dl">
    @if ($done)
        <h1 class="h3"><i class="fas fa-check-circle me-2"></i>{{ $sw ? 'Tumeacha' : 'Stopped' }}</h1>
        <p class="mb-0">{{ $sw ? 'Hatutakutumia tena SMS za kufuatilia ombi lako. Ukituhitaji, WhatsApp 0745 814 072.' : 'You will get no more SMS about your request. If you need us, WhatsApp 0745 814 072.' }}</p>
    @else
        <h1 class="h3">{{ $sw ? 'Usitumiwe tena SMS za ombi lako?' : 'Stop SMS about your request?' }}</h1>
        <form method="POST" action="/x/{{ $code }}">@csrf<button class="btn btn-brand btn-lg">{{ $sw ? 'Ndiyo, acha' : 'Yes, stop' }}</button></form>
    @endif
</div></div></section>
