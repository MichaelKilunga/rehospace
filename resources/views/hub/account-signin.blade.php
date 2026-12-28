<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero tight">
    <div class="container">
        <h1>{{ $app['name'] ? ($app['new'] ? ($sw ? 'Fungua akaunti: ' : 'Open an account: ') : ($sw ? 'Ingia: ' : 'Sign in: ')).$app['name'] : ($sw ? 'Akaunti ya RehoSpace' : 'RehoSpace account') }}</h1>
        <p class="lead mt-3">{{ $app['new'] ? ($sw ? 'Andika namba yako ya simu. Tutakutumia code kwa SMS.' : 'Enter your phone number. We will send you a code by SMS.') : ($fromApp
            ? ($sw ? 'Ingia mara moja tu, kisha urudi kwenye mfumo wako moja kwa moja.' : 'Sign in once, and you go straight back to your system.')
            : ($sw ? 'Akaunti moja kwa mifumo yako yote ya RehoSpace: RehoPOS, PillPointOne, PushSMS na mingine.' : 'One account for all your RehoSpace systems: RehoPOS, PillPointOne, PushSMS and more.')) }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:520px">
        @if (session('status'))<div class="alert alert-info">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        <div class="hub-dl">
            @unless ($app['new'] && $way === 'sms')
            <div class="row g-2 mb-4" role="tablist">
                <div class="col-6"><a role="tab" aria-selected="{{ $way === 'email' ? 'true' : 'false' }}" class="btn btn-lg w-100 {{ $way === 'email' ? 'btn-brand' : 'btn-outline-brand' }}" href="{{ $b }}/account"><i class="fas fa-envelope me-1"></i>{{ $sw ? 'Barua pepe' : 'Email' }}</a></div>
                <div class="col-6"><a role="tab" aria-selected="{{ $way === 'sms' ? 'true' : 'false' }}" class="btn btn-lg w-100 {{ $way === 'sms' ? 'btn-brand' : 'btn-outline-brand' }}" href="{{ $b }}/account?way=sms"><i class="fas fa-mobile-screen me-1"></i>{{ $sw ? 'Code ya SMS' : 'SMS code' }}</a></div>
            </div>
            @endunless

            @if ($way === 'email')
                <form method="POST" action="{{ $b }}/account/password" class="hub-form">
                    @csrf
                    <label class="form-label fw-semibold" for="ae">{{ $sw ? 'Barua pepe' : 'Email' }}</label>
                    <input id="ae" name="email" type="email" class="form-control form-control-lg mb-3" autocomplete="email" inputmode="email" value="{{ old('email') }}" required>
                    <label class="form-label fw-semibold" for="ap">{{ $sw ? 'Nenosiri' : 'Password' }}</label>
                    <input id="ap" name="password" type="password" class="form-control form-control-lg mb-2" autocomplete="current-password" required>
                    @error('email')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                    @error('password')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                    <button class="btn btn-brand btn-lg w-100 mt-2" type="submit">{{ $sw ? 'Ingia' : 'Sign in' }}</button>
                </form>
                <p class="text-center small text-muted mt-3 mb-0">{{ $sw ? 'Umesahau nenosiri, au huna?' : 'Forgot your password, or never set one?' }} <a href="{{ $b }}/account?way=sms">{{ $sw ? 'Ingia kwa code ya SMS' : 'Sign in with an SMS code' }}</a></p>
            @else
                <form method="POST" action="{{ $b }}/account/code" class="hub-form">
                    @csrf
                    <label class="form-label fw-semibold" for="aph">{{ $sw ? 'Namba ya simu' : 'Phone number' }}</label>
                    <input id="aph" name="phone" type="tel" class="form-control form-control-lg mb-2" inputmode="tel" autocomplete="tel" placeholder="0712 345 678" value="{{ old('phone') }}" required>
                    @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                    <button class="btn btn-brand btn-lg w-100 mt-2" type="submit">{{ $sw ? 'Nitumie code' : 'Send me a code' }}</button>
                </form>
                <p class="text-center small text-muted mt-3 mb-0">{{ $sw ? 'Mara ya kwanza? Code hii inakufungulia akaunti yako.' : 'First time? This code opens your account.' }}</p>
            @endif
        </div>
    </div>
</section>
