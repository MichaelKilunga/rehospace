<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero">
    <div class="container">
        <h1>{{ $sw ? 'Andika code' : 'Enter the code' }}</h1>
        <p class="lead mt-3">{{ $purpose === 'stop'
            ? ($sw ? 'Kama namba hii imesajiliwa, tumetuma code kwenda '.$phone.'.' : 'If this number is registered, we sent a code to '.$phone.'.')
            : ($sw ? 'Tumetuma code ya tarakimu 6 kwenda '.$phone.'.' : 'We sent a 6-digit code to '.$phone.'.') }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:520px">
        <div class="hub-dl">
            @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
            @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            <form method="POST" action="{{ $b }}/{{ $path }}/confirm" class="hub-form">
                @csrf
                <label class="form-label fw-semibold" for="jc">{{ $sw ? 'Code kutoka kwenye SMS' : 'Code from the SMS' }}</label>
                <input id="jc" name="code" class="form-control mb-3 text-center fs-3" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9 ]*" required autofocus>
                @error('code')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <button class="btn btn-brand btn-lg w-100" type="submit">{{ $purpose === 'stop' ? ($sw ? 'Niondoe' : 'Unsubscribe me') : ($purpose === 'signin' ? ($sw ? 'Ingia' : 'Sign in') : ($sw ? 'Thibitisha' : 'Confirm')) }}</button>
            </form>
            <form method="POST" action="{{ $b }}/join/resend" class="mt-3 text-center">
                @csrf
                <button class="btn btn-link p-0">{{ $sw ? 'Sijapata code, nitumie tena' : 'No code? Send it again' }}</button>
            </form>
            <p class="text-center small mt-2 mb-0"><a href="{{ $b }}/{{ $path === 'familia/signin' ? 'familia' : $path }}">{{ $sw ? 'Badilisha namba' : 'Change the number' }}</a></p>
        </div>
    </div>
</section>
