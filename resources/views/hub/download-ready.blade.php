<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero">
    <div class="container">
        <h1>{{ $sw ? 'Code yako iko tayari' : 'Your code is ready' }}</h1>
        <p class="lead mt-3">{{ $app['name'] }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        <div class="row g-5">
            <div class="col-lg-6">
                <div class="hub-dl text-center">
                    <p class="mb-2">{{ $sw ? 'Code yako ya kupakua' : 'Your download code' }}</p>
                    <div class="hub-code">{{ $download->code }}</div>
                    <p class="text-muted mt-3">{{ $sw ? 'Tumekutumia pia kwa SMS. Iandike ukifungua app mara ya kwanza.' : 'We also sent it by SMS. Type it when you first open the app.' }}</p>
                    @if ($release)
                        <a class="btn btn-brand btn-lg w-100 mt-2" href="{{ $getUrl }}" rel="nofollow"><i class="fas fa-download me-2"></i>{{ $sw ? 'Pakua sasa' : 'Download now' }} ({{ $release->sizeMb() }} MB)</a>
                        <p class="hub-meta mt-3 mb-0">{{ $release->file_name }} &middot; SHA256 {{ $release->sha256 }}</p>
                    @endif
                </div>
            </div>
            <div class="col-lg-6">
                <h2 class="h4">{{ $sw ? 'Hatua zinazofuata' : 'Next steps' }}</h2>
                <ol class="hub-steps mt-3">
                    <li>{{ $sw ? 'Fungua faili ulilopakua na ubofye Next hadi imalizike.' : 'Open the downloaded file and click Next until it finishes.' }}</li>
                    <li>{{ $sw ? 'Fungua app na uandike code '.$download->code.'.' : 'Open the app and type the code '.$download->code.'.' }}</li>
                    <li>{{ $sw ? 'Uza kwa siku 7 bure, kisha nunua ndani ya app.' : 'Sell free for 7 days, then buy inside the app.' }}</li>
                </ol>
                <a class="btn btn-whatsapp mt-2" href="https://wa.me/255745814072?text={{ rawurlencode(($sw ? 'Habari, nimepakua ' : 'Hello, I downloaded ').$app['name'].' ('.$download->code.')') }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-2"></i>{{ $sw ? 'Msaada WhatsApp' : 'Help on WhatsApp' }}</a>
            </div>
        </div>
    </div>
</section>
