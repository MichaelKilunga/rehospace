<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero tight">
    <div class="container">
        <h1>{{ $sw ? 'Andika code' : 'Enter the code' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Tumetuma code ya tarakimu 6 kwenda '.$phone.'.' : 'We sent a 6-digit code to '.$phone.'.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:520px">
        <div class="hub-dl">
            @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            <form method="POST" action="{{ $b }}/account/code/confirm" class="hub-form">
                @csrf
                <label class="form-label fw-semibold" for="ac">{{ $sw ? 'Code kutoka kwenye SMS' : 'Code from the SMS' }}</label>
                <input id="ac" name="code" class="form-control mb-3 text-center fs-3" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" required autofocus>
                @error('code')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <button class="btn btn-brand btn-lg w-100" type="submit">{{ $sw ? 'Ingia' : 'Sign in' }}</button>
            </form>
            <p class="text-center small mt-3 mb-0"><a href="{{ $b }}/account?way=sms">{{ $sw ? 'Sijapata code / badilisha namba' : 'No code? / Change the number' }}</a></p>
        </div>
    </div>
</section>
