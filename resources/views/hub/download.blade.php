<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $sw ? '/sw/' : '/' }}">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item"><a href="{{ $sw ? '/sw/download' : '/download' }}">{{ $sw ? 'Pakua' : 'Download' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $app['name'] }}</li></ol></nav>
        <h1>{{ $sw ? 'Pakua '.$app['name'].' bure' : 'Download '.$app['name'].' free' }}</h1>
        <p class="lead mt-3">{{ $app['for'][$sw ? 0 : 1] }} {{ $sw ? 'Siku 7 bure, kisha nunua ndani ya app.' : '7 days free, then buy inside the app.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        @if ($product === 'rehopos')
            <div class="row mb-5">@include('hub.phone-app')</div>
        @endif
        <div class="row g-5">
            <div class="col-lg-6">
                <div class="hub-dl">
                    @if ($on)
                        <h2>{{ $sw ? 'Hatua 1: tuambie wewe ni nani' : 'Step 1: tell us who you are' }}</h2>
                        <p class="text-muted">{{ $sw ? 'Tutakutumia code kwa SMS. Utaiandika ukifungua app mara ya kwanza, ili tukusaidie haraka.' : 'We send you a code by SMS. Type it when you first open the app, so we can help you quickly.' }}</p>
                        <form method="POST" action="{{ ($sw ? '/sw' : '').'/download/'.$product }}" class="hub-form">
                            @csrf
                            <input type="hidden" name="ref" value="{{ $ref }}">
                            <input type="hidden" name="p" value="{{ $platform }}">
                            <div class="d-none" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                            <label class="form-label fw-semibold" for="bn">{{ $sw ? 'Jina la biashara' : 'Business name' }}</label>
                            <input id="bn" type="text" name="business_name" class="form-control mb-3 @error('business_name') is-invalid @enderror" value="{{ old('business_name') }}" required maxlength="120" autocomplete="organization" placeholder="{{ $sw ? 'mfano: Duka la Baraka' : 'e.g. Baraka Shop' }}">
                            @error('business_name')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                            <label class="form-label fw-semibold" for="ph">{{ $sw ? 'Namba ya simu' : 'Phone number' }}</label>
                            <input id="ph" type="tel" name="phone" class="form-control mb-3 @error('phone') is-invalid @enderror" value="{{ old('phone') }}" required inputmode="tel" autocomplete="tel" placeholder="0712 345 678">
                            @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                            <button class="btn btn-brand btn-lg w-100" type="submit"><i class="fas fa-download me-2"></i>{{ $sw ? 'Pata code na upakue' : 'Get my code and download' }}</button>
                        </form>
                        @if ($release)
                            <p class="hub-meta mt-3 mb-0">{{ $release->file_name }} &middot; {{ $release->sizeMb() }} MB &middot; SHA256 {{ $release->sha256 }}</p>
                        @endif
                    @else
                        <h2>{{ $sw ? 'Upakuaji unaandaliwa' : 'Downloads are being prepared' }}</h2>
                        <p>{{ $sw ? 'Tuandikie WhatsApp tukutumie link na tukusaidie kusakinisha.' : 'Message us on WhatsApp and we will send the link and help you install.' }}</p>
                        <a class="btn btn-whatsapp btn-lg w-100" href="https://wa.me/255745814072?text={{ rawurlencode(($sw ? 'Habari, naomba link ya kupakua ' : 'Hello, please send me the download link for ').$app['name'].($ref ? ' ('.$ref.')' : '')) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-2"></i>WhatsApp</a>
                    @endif
                </div>
            </div>
            <div class="col-lg-6">
                <h2 class="h4">{{ $sw ? 'Jinsi ya kuanza' : 'How to start' }}</h2>
                <ol class="hub-steps mt-3">
                    <li>{{ $sw ? 'Pakua faili kwenye kompyuta ya Windows 10 au 11.' : 'Download the file on a Windows 10 or 11 computer.' }}</li>
                    <li>{{ $sw ? 'Ifungue na ubofye Next hadi imalizike. Inachukua dakika chache.' : 'Open it and click Next until it finishes. It takes a few minutes.' }}</li>
                    <li>{{ $sw ? 'Fungua app, andika jina la biashara na code uliyotumiwa kwa SMS.' : 'Open the app and type your business name and the code we sent by SMS.' }}</li>
                    <li>{{ $sw ? 'Uza kwa siku 7 bure. Siku zikiisha, bofya "Nunua leseni" na ulipe kwa simu.' : 'Sell free for 7 days. When they end, tap "Buy licence" and pay by mobile money.' }}</li>
                </ol>
                <p class="text-muted">{{ $sw ? 'Inahitaji internet mara moja tu, kusajili. Baada ya hapo inafanya kazi bila internet.' : 'It needs internet once, to register. After that it works with no internet.' }}</p>
                <p class="mb-0"><a href="https://wa.me/255745814072?text={{ rawurlencode($sw ? 'Habari, naomba msaada wa kusakinisha '.$app['name'] : 'Hello, I need help installing '.$app['name']) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-1"></i>{{ $sw ? 'Unahitaji msaada? Tuandikie WhatsApp.' : 'Need help? Message us on WhatsApp.' }}</a></p>
            </div>
        </div>
    </div>
</section>
