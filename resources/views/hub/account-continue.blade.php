<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero tight">
    <div class="container"><h1>{{ ($app['new'] ? ($sw ? 'Fungua akaunti' : 'Open an account') : ($sw ? 'Ingia' : 'Sign in')).($app['name'] ? ': '.$app['name'] : '') }}</h1></div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:520px">
        <form class="hub-dl text-center" method="POST" action="{{ $b }}/account/continue">@csrf
            @if ($c->name)<div class="h4 mb-1">{{ $c->name }}</div>@endif
            <div class="fs-5 mb-4">{{ \App\Support\Phone::pretty($c->phone) }}</div>
            <button class="btn btn-brand btn-lg w-100 mb-3" name="as" value="me">{{ $sw ? 'Endelea' : 'Continue' }}</button>
            <button class="btn btn-outline-brand btn-lg w-100" name="as" value="other">{{ $sw ? 'Tumia namba nyingine' : 'Use another number' }}</button>
        </form>
    </div>
</section>