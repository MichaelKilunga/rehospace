<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="section">
    <div class="container" style="max-width:640px">
        <div class="hub-dl">
            @if ($e->stopped_at)
                <h1 class="h3"><i class="fas fa-check-circle me-2"></i>{{ $sw ? 'Umeacha kozi hii' : 'You stopped this course' }}</h1>
                <p>{{ $sw ? 'Hutapokea tena masomo ya "'.$e->course->title.'" kwa SMS. Masomo bado yapo hapa mtandaoni ukitaka kuendelea mwenyewe.' : 'You will not get more lessons of "'.$e->course->title.'" by SMS. The lessons stay online if you want to carry on yourself.' }}</p>
                <a class="btn btn-outline-brand" href="{{ $e->course->url() }}">{{ $sw ? 'Fungua kozi' : 'Open the course' }}</a>
            @else
                <h1 class="h3">{{ $sw ? 'Acha kupokea kozi hii kwa SMS?' : 'Stop getting this course by SMS?' }}</h1>
                <p>"{{ $e->course->title }}"</p>
                <form method="POST" action="{{ $b }}/learn/stop/{{ $token }}">@csrf<button class="btn btn-brand btn-lg">{{ $sw ? 'Ndiyo, acha' : 'Yes, stop' }}</button></form>
                <p class="small text-muted mt-3">{{ $sw ? 'Kuacha ujumbe wote wa RehoSpace, tumia ' : 'To stop all RehoSpace messages, use ' }}<a href="{{ $b }}/stop">{{ $sw ? 'ukurasa wa kuacha' : 'the stop page' }}</a>.</p>
            @endif
        </div>
    </div>
</section>
