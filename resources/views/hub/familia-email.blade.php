<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="section">
    <div class="container" style="max-width:640px">
        <div class="hub-dl">
            @if ($kind === 'expired')
                <h1 class="h3">{{ $sw ? 'Kiungo hiki hakitumiki tena' : 'This link no longer works' }}</h1>
                <p>{{ $sw ? 'Muda wake umeisha au barua pepe imebadilishwa. Jiunge tena ukiweka barua pepe yako, tutakutumia kiungo kipya.' : 'It has expired, or the email address was changed. Join again with your email and we will send a new link.' }}</p>
                <a class="btn btn-brand" href="{{ $b }}/familia">{{ $sw ? 'Fungua Familia ya RehoSpace' : 'Open the RehoSpace Family' }}</a>
            @elseif ($kind === 'confirm' && $done)
                <h1 class="h3"><i class="fas fa-check-circle me-2"></i>{{ $sw ? 'Barua pepe yako imethibitishwa' : 'Your email is confirmed' }}</h1>
                <p>{{ $sw ? 'Sasa utapata habari ulizochagua kwa barua pepe pia. Kila barua pepe ina kiungo cha kuacha.' : 'You will now get the news you chose by email too. Every email has a link to stop.' }}</p>
            @elseif ($kind === 'confirm')
                <h1 class="h3">{{ $sw ? 'Upokee habari zetu kwa barua pepe?' : 'Get our news by email?' }}</h1>
                <form method="POST" class="mt-3">@csrf<button class="btn btn-brand btn-lg">{{ $sw ? 'Ndiyo, nitumieni' : 'Yes, send them' }}</button></form>
            @elseif ($done)
                <h1 class="h3"><i class="fas fa-check-circle me-2"></i>{{ $sw ? 'Hutapokea tena barua pepe zetu' : 'You will not get our emails again' }}</h1>
                <p>{{ $sw ? 'Kama unataka kuacha SMS pia, tumia ' : 'To stop our SMS as well, use ' }}<a href="{{ $b }}/stop">{{ $sw ? 'ukurasa wa kuacha' : 'the stop page' }}</a>.</p>
            @else
                <h1 class="h3">{{ $sw ? 'Uache kupokea barua pepe za RehoSpace?' : 'Stop getting RehoSpace emails?' }}</h1>
                <form method="POST" class="mt-3">@csrf<button class="btn btn-brand btn-lg">{{ $sw ? 'Ndiyo, acha' : 'Yes, stop' }}</button></form>
            @endif
        </div>
    </div>
</section>
